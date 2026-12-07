<?php

namespace App\Services;

require_once __DIR__ . '/WhatsAppNotificationService.php';
require_once __DIR__ . '/EmailNotificationService.php';
require_once __DIR__ . '/EmpresaService.php';

/**
 * Homologação sindical (rescisão de colaborador demitido assistida pelo sindicato).
 *
 * Fluxo: o funcionário agenda a homologação no Portal do Colaborador (menu "Homologação"): sindicato,
 * dia, horário, endereço ou link da reunião on-line. O RH vê os agendamentos no painel, com data, hora,
 * local e link para acessar na data. Opcionalmente o RH pode antes pedir ao funcionário que agende
 * (pedido "aguardando", com aviso por WhatsApp + e-mail).
 * Avisos por WhatsApp + e-mail: pedido para agendar, cobrança se não agendar em COBRANCA_DIAS,
 * confirmação do agendamento, lembrete antes da data (cron/lembretes_homologacao.php) e aviso ao
 * remarcar/cancelar. O RH recebe um e-mail quando o funcionário agenda, altera ou cancela: vai para quem
 * fez o pedido ou, se o funcionário agendou sozinho, para VB_EMAIL_RH (se configurado).
 * Se o funcionário não conseguir, o RH ainda pode agendar por ele ("Agendar pelo colaborador").
 * Dados em data/homologacoes.json; as mensagens vão para as filas de WhatsApp e e-mail.
 *
 * Status: aguardando (funcionário ainda não agendou) | agendado (com data, sem aviso enviado) |
 *         enviado (com data, funcionário avisado) | realizado | cancelado.
 */
class HomologacaoService
{
    public const STATUS = ['aguardando', 'agendado', 'enviado', 'realizado', 'cancelado'];
    public const ATIVOS = ['aguardando', 'agendado', 'enviado'];
    public const COM_DATA = ['agendado', 'enviado'];
    public const DOCUMENTOS_PADRAO = [
        'Documento de identidade (RG ou CNH)',
        'CPF',
        'Carteira de Trabalho (CTPS)',
        'Termo de Rescisão do Contrato de Trabalho (TRCT)',
        'Guias de seguro-desemprego',
        'Extrato do FGTS',
        'Comprovante de aviso prévio',
        'Exame demissional (ASO)',
    ];
    public const LEMBRETE_DIAS = [1, 2, 3, 5, 7];
    /** Dias sem agendar até o funcionário receber a cobrança (uma vez). */
    public const COBRANCA_DIAS = 2;

    private string $arquivo;
    private WhatsAppNotificationService $whatsapp;
    private EmailNotificationService $email;

    public function __construct(private ColaboradorService $colaboradores)
    {
        // Data/hora do agendamento é horário de Brasília (o PHP daqui usa outro fuso por padrão)
        date_default_timezone_set('America/Sao_Paulo');
        $this->arquivo = dirname(__DIR__) . '/data/homologacoes.json';
        $this->whatsapp = new WhatsAppNotificationService();
        $this->email = new EmailNotificationService();
    }

    // ---------------------------------------------------------------- consulta

    public function listar(): array
    {
        $lista = $this->todos();
        usort($lista, function ($a, $b) {
            $ativoA = in_array($a['status'], self::ATIVOS, true) ? 0 : 1;
            $ativoB = in_array($b['status'], self::ATIVOS, true) ? 0 : 1;
            if ($ativoA !== $ativoB) return $ativoA <=> $ativoB;
            return $ativoA === 0 ? strcmp($a['data_hora'] ?? '', $b['data_hora'] ?? '') : strcmp($b['data_hora'] ?? '', $a['data_hora'] ?? '');
        });
        return $lista;
    }

    /** Colaboradores para o seletor do RH (com os contatos que receberão a mensagem). */
    public function colaboradoresParaSeletor(): array
    {
        return array_map(fn($c) => [
            'matricula' => $c['matricula'],
            'nome' => $c['nome'],
            'cargo' => $c['cargo'] ?? '',
            'empresa' => EmpresaService::doColaborador($c),
            'telefone' => $c['telefone_atual'] ?? '',
            'email' => $c['email'] ?? '',
        ], $this->colaboradores->getAll());
    }

    /** Sindicatos já usados, para sugerir no cadastro. */
    public function sindicatosUsados(): array
    {
        $vistos = [];
        foreach ($this->todos() as $h) {
            if (trim((string)($h['sindicato'] ?? '')) === '') continue;
            $chave = mb_strtolower($h['sindicato']);
            $vistos[$chave] ??= ['sindicato' => $h['sindicato'], 'local' => $h['local'] ?? ''];
        }
        return array_values($vistos);
    }

    /** Homologação do colaborador que ainda interessa a ele (ativa ou já realizada), a mais recente. */
    public function doColaborador(string $matricula): ?array
    {
        $ativa = null;
        $ultima = null;
        foreach ($this->todos() as $h) {
            if (($h['matricula'] ?? '') !== $matricula || $h['status'] === 'cancelado') continue;
            if (in_array($h['status'], self::ATIVOS, true)) $ativa = $h;
            elseif ($ultima === null || strcmp($h['criado_em'], $ultima['criado_em']) > 0) $ultima = $h;
        }
        return $ativa ?? $ultima;
    }

    // ---------------------------------------------------------------- ações do RH

    /**
     * O RH indica que o colaborador precisa homologar no sindicato. Sem data_hora, o pedido fica
     * "aguardando" o funcionário agendar pelo portal; com data_hora, o RH já agenda por ele.
     */
    public function criar(array $dados, string $autor): array
    {
        $colab = $this->colaboradorPorMatricula((string)($dados['matricula'] ?? ''));
        if (!$colab) return ['erro' => 'Escolha o colaborador demitido.', 'status' => 422];

        $comData = trim((string)($dados['data_hora'] ?? '')) !== '';
        if ($comData) {
            $campos = $this->validarAgendamento($dados);
            if (isset($campos['erro'])) return $campos;
        } else {
            $campos = $this->camposSemData($dados);
            if (isset($campos['erro'])) return $campos;
        }

        $contatos = $this->validarContatos($dados, $colab);
        if (isset($contatos['erro'])) return $contatos;

        $dataDemissao = trim((string)($dados['data_demissao'] ?? ''));
        if ($dataDemissao !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataDemissao)) return ['erro' => 'Data da demissão inválida.', 'status' => 422];

        $dias = (int)($dados['lembrete_dias'] ?? 2);
        if (!in_array($dias, self::LEMBRETE_DIAS, true)) $dias = 2;

        $resposta = null;
        $this->transacao(function (array &$lista) use (&$resposta, $colab, $campos, $contatos, $dataDemissao, $dias, $autor, $dados, $comData) {
            foreach ($lista as $h) {
                if ($h['matricula'] === $colab['matricula'] && in_array($h['status'], self::ATIVOS, true)) {
                    $resposta = ['erro' => 'Já existe uma homologação em andamento para este colaborador.', 'status' => 409];
                    return;
                }
            }
            $h = [
                'id' => 'HOM-' . date('YmdHis') . '-' . substr(md5(uniqid('', true)), 0, 5),
                'matricula' => $colab['matricula'],
                'colaborador_id' => (int)$colab['id'],
                'colaborador_nome' => $colab['nome'],
                'cargo' => $colab['cargo'] ?? '',
                'empresa' => EmpresaService::doColaborador($colab),
                'telefone' => $contatos['telefone'],
                'email' => $contatos['email'],
                'data_demissao' => $dataDemissao,
                'lembrete_dias' => $dias,
                'status' => $comData ? 'agendado' : 'aguardando',
                'agendado_por' => $comData ? 'rh' : null,
                'agendado_em' => $comData ? date('Y-m-d H:i:s') : null,
                'criado_por' => $autor,
                'criado_em' => date('Y-m-d H:i:s'),
                'lembrete_enviado_em' => null,
                'cobranca_enviada_em' => null,
                'envios' => [],
                'historico' => [['em' => date('Y-m-d H:i:s'), 'por' => $autor, 'evento' => $comData ? 'Agendado pelo RH' : 'Pedido para o colaborador agendar']],
            ] + $campos;

            if (!empty($dados['enviar_convite'])) {
                $this->disparar($h, $comData ? 'convite' : 'solicitacao', $autor);
            }
            $lista[] = $h;
            $resposta = ['sucesso' => true, 'homologacao' => $h];
        });
        return $resposta;
    }

    /** acao: reenviar | remarcar (sem data = agendar pelo colaborador) | cancelar | realizar */
    public function acao(string $id, string $acao, array $dados, string $autor): array
    {
        $resposta = ['erro' => 'Agendamento não encontrado.', 'status' => 404];
        $this->transacao(function (array &$lista) use ($id, $acao, $dados, $autor, &$resposta) {
            foreach ($lista as &$h) {
                if ($h['id'] !== $id) continue;
                if (!in_array($h['status'], self::ATIVOS, true)) {
                    $resposta = ['erro' => 'Este agendamento já está ' . $h['status'] . ' e não pode mais ser alterado.', 'status' => 409];
                    return;
                }
                $aguardando = $h['status'] === 'aguardando';
                switch ($acao) {
                    case 'reenviar':
                        $this->disparar($h, $aguardando ? 'solicitacao' : 'reenvio', $autor);
                        break;
                    case 'remarcar':
                        $campos = $this->validarAgendamento($dados + $h);
                        if (isset($campos['erro'])) { $resposta = $campos; return; }
                        $motivo = trim((string)($dados['motivo'] ?? ''));
                        if ($aguardando) {
                            $h = $campos + $h;
                            $h['status'] = 'agendado';
                            $h['agendado_por'] = 'rh';
                            $h['agendado_em'] = date('Y-m-d H:i:s');
                            $h['historico'][] = ['em' => date('Y-m-d H:i:s'), 'por' => $autor, 'evento' => 'Agendado pelo RH para ' . $h['data_hora']];
                            $this->disparar($h, 'convite', $autor);
                            break;
                        }
                        $anterior = $h['data_hora'];
                        $h = $campos + $h;
                        $h['lembrete_enviado_em'] = null;
                        $h['historico'][] = ['em' => date('Y-m-d H:i:s'), 'por' => $autor, 'evento' => 'Remarcado de ' . $anterior . ' para ' . $h['data_hora'], 'motivo' => $motivo];
                        $h['motivo_alteracao'] = $motivo;
                        $this->disparar($h, 'remarcacao', $autor);
                        break;
                    case 'cancelar':
                        $h['motivo_alteracao'] = trim((string)($dados['motivo'] ?? ''));
                        $h['historico'][] = ['em' => date('Y-m-d H:i:s'), 'por' => $autor, 'evento' => 'Cancelado', 'motivo' => $h['motivo_alteracao']];
                        $this->disparar($h, 'cancelamento', $autor);
                        $h['status'] = 'cancelado';
                        break;
                    case 'realizar':
                        if ($aguardando) { $resposta = ['erro' => 'O colaborador ainda não agendou a homologação.', 'status' => 409]; return; }
                        $h['status'] = 'realizado';
                        $h['historico'][] = ['em' => date('Y-m-d H:i:s'), 'por' => $autor, 'evento' => 'Marcado como realizado'];
                        break;
                    default:
                        $resposta = ['erro' => 'Ação inválida.', 'status' => 422];
                        return;
                }
                $resposta = ['sucesso' => true, 'homologacao' => $h];
                return;
            }
        });
        return $resposta;
    }

    public function remover(string $id): array
    {
        $achou = false;
        $this->transacao(function (array &$lista) use ($id, &$achou) {
            $antes = count($lista);
            $lista = array_values(array_filter($lista, fn($h) => $h['id'] !== $id));
            $achou = count($lista) < $antes;
        });
        return $achou ? ['sucesso' => true] : ['erro' => 'Agendamento não encontrado.', 'status' => 404];
    }

    // ---------------------------------------------------------------- ações do colaborador

    /**
     * O funcionário informa, no portal, o dia e o horário que combinou com o sindicato.
     * Vale para o primeiro agendamento e para alterar a data depois (enquanto não foi realizada).
     */
    public function agendarPeloColaborador(array $colab, array $dados): array
    {
        $resposta = null;
        $paraRh = null;
        $this->transacao(function (array &$lista) use ($colab, $dados, &$resposta, &$paraRh) {
            foreach ($lista as &$h) {
                if ($h['matricula'] !== $colab['matricula'] || !in_array($h['status'], self::ATIVOS, true)) continue;

                $campos = $this->validarAgendamento($dados + ['documentos' => $h['documentos'] ?? [], 'observacoes' => $h['observacoes'] ?? '']);
                if (isset($campos['erro'])) { $resposta = $campos; return; }
                $contatos = $this->validarContatos($dados + ['telefone' => $h['telefone'], 'email' => $h['email']], $colab);
                if (isset($contatos['erro'])) { $resposta = $contatos; return; }

                $primeiro = $h['status'] === 'aguardando';
                $anterior = $h['data_hora'] ?? '';
                if (!$primeiro && $anterior === $campos['data_hora'] && $h['sindicato'] === $campos['sindicato'] && ($h['local'] ?? '') === $campos['local'] && ($h['link'] ?? '') === $campos['link']) {
                    $h['telefone'] = $contatos['telefone'];
                    $h['email'] = $contatos['email'];
                    $resposta = ['sucesso' => true, 'homologacao' => $h];
                    return;
                }
                $h = $contatos + $campos + $h;
                $h['status'] = 'agendado';
                $h['agendado_por'] = 'colaborador';
                $h['agendado_em'] = date('Y-m-d H:i:s');
                $h['lembrete_enviado_em'] = null;
                $h['motivo_alteracao'] = '';
                $h['historico'][] = [
                    'em' => date('Y-m-d H:i:s'),
                    'por' => $colab['matricula'],
                    'evento' => $primeiro ? 'Agendado pelo colaborador para ' . $h['data_hora'] : 'Colaborador alterou de ' . $anterior . ' para ' . $h['data_hora'],
                ];
                $this->disparar($h, 'confirmacao', 'colaborador');
                $paraRh = [$h, $primeiro ? 'agendou' : 'alterou', $anterior];
                $resposta = ['sucesso' => true, 'homologacao' => $h];
                return;
            }
            unset($h);

            // Sem pedido do RH: o próprio funcionário abre o agendamento
            $campos = $this->validarAgendamento($dados + ['documentos' => self::DOCUMENTOS_PADRAO]);
            if (isset($campos['erro'])) { $resposta = $campos; return; }
            $contatos = $this->validarContatos($dados, $colab);
            if (isset($contatos['erro'])) { $resposta = $contatos; return; }
            $dataDemissao = trim((string)($dados['data_demissao'] ?? ''));
            if ($dataDemissao !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataDemissao)) { $resposta = ['erro' => 'Data da demissão inválida.', 'status' => 422]; return; }
            $h = [
                'id' => 'HOM-' . date('YmdHis') . '-' . substr(md5(uniqid('', true)), 0, 5),
                'matricula' => $colab['matricula'],
                'colaborador_id' => (int)$colab['id'],
                'colaborador_nome' => $colab['nome'],
                'cargo' => $colab['cargo'] ?? '',
                'empresa' => EmpresaService::doColaborador($colab),
                'data_demissao' => $dataDemissao,
                'lembrete_dias' => 2,
                'status' => 'agendado',
                'agendado_por' => 'colaborador',
                'agendado_em' => date('Y-m-d H:i:s'),
                'criado_por' => $colab['matricula'],
                'criado_em' => date('Y-m-d H:i:s'),
                'lembrete_enviado_em' => null,
                'cobranca_enviada_em' => null,
                'envios' => [],
                'historico' => [['em' => date('Y-m-d H:i:s'), 'por' => $colab['matricula'], 'evento' => 'Agendado pelo colaborador no portal']],
            ] + $contatos + $campos;
            $this->disparar($h, 'confirmacao', 'colaborador');
            $lista[] = $h;
            $paraRh = [$h, 'agendou', ''];
            $resposta = ['sucesso' => true, 'homologacao' => $h];
        });
        if ($paraRh) $this->avisarRh(...$paraRh);
        return $resposta;
    }

    /** O funcionário desiste do agendamento que ele mesmo fez (ex.: marcou errado). */
    public function cancelarPeloColaborador(array $colab, string $motivo = ''): array
    {
        $resposta = ['erro' => 'Você não tem homologação agendada.', 'status' => 404];
        $paraRh = null;
        $this->transacao(function (array &$lista) use ($colab, $motivo, &$resposta, &$paraRh) {
            foreach ($lista as &$h) {
                if ($h['matricula'] !== $colab['matricula'] || !in_array($h['status'], self::COM_DATA, true)) continue;
                $h['motivo_alteracao'] = mb_substr(trim($motivo), 0, 200);
                $h['historico'][] = ['em' => date('Y-m-d H:i:s'), 'por' => $colab['matricula'], 'evento' => 'Cancelado pelo colaborador', 'motivo' => $h['motivo_alteracao']];
                $h['status'] = 'cancelado';
                $paraRh = [$h, 'cancelou', $h['data_hora']];
                $resposta = ['sucesso' => true];
                return;
            }
        });
        if ($paraRh) $this->avisarRh(...$paraRh);
        return $resposta;
    }

    // ---------------------------------------------------------------- lembretes (cron)

    /**
     * Envia os lembretes que já venceram a janela e ainda não foram enviados, e a cobrança
     * de quem ainda não agendou. Idempotente: lembrete_enviado_em e cobranca_enviada_em evitam reenvio.
     */
    public function enviarLembretesPendentes(?int $agora = null, bool $simular = false): array
    {
        $agora ??= time();
        $resumo = ['enviados' => [], 'ignorados' => 0];
        $this->transacao(function (array &$lista) use ($agora, $simular, &$resumo) {
            foreach ($lista as &$h) {
                if ($h['status'] === 'aguardando') {
                    if (!empty($h['cobranca_enviada_em']) || empty($h['envios'])) { $resumo['ignorados']++; continue; }
                    $pedido = $this->ultimoEnvioDe($h, ['solicitacao']);
                    if ($pedido === null || $agora < $pedido + self::COBRANCA_DIAS * 86400) { $resumo['ignorados']++; continue; }
                    $resumo['enviados'][] = $h['id'] . ' · ' . $h['colaborador_nome'] . ' · cobrança para agendar';
                    if ($simular) continue;
                    $h['cobranca_enviada_em'] = date('Y-m-d H:i:s', $agora);
                    $this->disparar($h, 'cobranca', 'cron');
                    continue;
                }
                if (!in_array($h['status'], self::COM_DATA, true) || !empty($h['lembrete_enviado_em'])) continue;
                $quando = strtotime($h['data_hora']);
                if ($quando === false || $quando <= $agora) { $resumo['ignorados']++; continue; }

                $janela = $quando - $h['lembrete_dias'] * 86400;
                $ultimoAviso = $this->ultimoEnvioDe($h, ['convite', 'remarcacao', 'confirmacao']);
                // Se a data foi combinada já dentro da janela, o lembrete vai 3 horas antes
                if ($ultimoAviso !== null && $ultimoAviso >= $janela) $janela = $quando - 3 * 3600;
                if ($ultimoAviso !== null && $ultimoAviso >= $janela) { $resumo['ignorados']++; continue; }
                if ($agora < $janela) { $resumo['ignorados']++; continue; }

                $resumo['enviados'][] = $h['id'] . ' · ' . $h['colaborador_nome'] . ' · ' . $h['data_hora'];
                if ($simular) continue;
                $h['lembrete_enviado_em'] = date('Y-m-d H:i:s', $agora);
                $this->disparar($h, 'lembrete', 'cron');
            }
        });
        return $resumo;
    }

    // ---------------------------------------------------------------- internos

    private function ultimoEnvioDe(array $h, array $tipos): ?int
    {
        $ult = null;
        foreach ($h['envios'] as $e) {
            if (in_array($e['tipo'], $tipos, true)) $ult = max($ult ?? 0, strtotime($e['em']));
        }
        return $ult;
    }

    private function validarContatos(array $d, array $colab): array
    {
        $telefone = trim((string)($d['telefone'] ?? '')) ?: ($colab['telefone_atual'] ?? '');
        $email = trim((string)($d['email'] ?? '')) ?: ($colab['email'] ?? '');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['erro' => 'O e-mail informado não é válido.', 'status' => 422];
        if (preg_replace('/\D/', '', $telefone) === '' && $email === '') {
            return ['erro' => 'Informe ao menos um contato (WhatsApp ou e-mail) para os avisos da homologação.', 'status' => 422];
        }
        return ['telefone' => mb_substr($telefone, 0, 30), 'email' => mb_substr($email, 0, 150)];
    }

    /** Pedido sem data: sindicato e local são sugestões do RH (opcionais). */
    private function camposSemData(array $d): array
    {
        $link = $this->validarLink($d);
        if (is_array($link)) return $link;
        return [
            'sindicato' => mb_substr(trim((string)($d['sindicato'] ?? '')), 0, 120),
            'local' => mb_substr(trim((string)($d['local'] ?? '')), 0, 200),
            'link' => $link,
            'data_hora' => '',
            'observacoes' => mb_substr(trim((string)($d['observacoes'] ?? '')), 0, 1000),
            'documentos' => $this->documentos($d),
        ];
    }

    private function validarAgendamento(array $d): array
    {
        $sindicato = trim((string)($d['sindicato'] ?? ''));
        if ($sindicato === '') return ['erro' => 'Informe o sindicato.', 'status' => 422];
        $dataHora = str_replace('T', ' ', trim((string)($d['data_hora'] ?? '')));
        $ts = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $dataHora) ? strtotime($dataHora) : false;
        if ($ts === false) return ['erro' => 'Informe a data e a hora da homologação.', 'status' => 422];
        if ($ts <= time()) return ['erro' => 'A data e hora precisam ser futuras.', 'status' => 422];
        $link = $this->validarLink($d);
        if (is_array($link)) return $link;

        return [
            'sindicato' => mb_substr($sindicato, 0, 120),
            'local' => mb_substr(trim((string)($d['local'] ?? '')), 0, 200),
            'link' => $link,
            'data_hora' => date('Y-m-d H:i', $ts),
            'observacoes' => mb_substr(trim((string)($d['observacoes'] ?? '')), 0, 1000),
            'documentos' => $this->documentos($d),
        ];
    }

    /** Link da sala on-line (Meet, Teams, Zoom...), quando a homologação não é presencial. */
    private function validarLink(array $d): string|array
    {
        $link = trim((string)($d['link'] ?? ''));
        if ($link === '') return '';
        if (!preg_match('#^https?://#i', $link)) $link = 'https://' . $link;
        if (!filter_var($link, FILTER_VALIDATE_URL) || mb_strlen($link) > 500) return ['erro' => 'O link da reunião não é um endereço válido.', 'status' => 422];
        return $link;
    }

    private function documentos(array $d): array
    {
        $docs = array_values(array_unique(array_filter(array_map(fn($x) => trim((string)$x), (array)($d['documentos'] ?? [])), fn($x) => $x !== '')));
        return array_slice(array_map(fn($x) => mb_substr($x, 0, 120), $docs), 0, 20);
    }

    /** Monta e registra as mensagens de WhatsApp e e-mail e atualiza o status. */
    private function disparar(array &$h, string $tipo, string $autor): void
    {
        [$assunto, $texto] = $this->mensagem($h, $tipo);
        $extra = ['homologacao_id' => $h['id'], 'evento' => $tipo];
        $wpp = $this->whatsapp->registrarMensagem((int)$h['colaborador_id'], $h['colaborador_nome'], (string)$h['telefone'], $texto, 'homologacao', $extra);
        $eml = $this->email->enviar((int)$h['colaborador_id'], $h['colaborador_nome'], (string)$h['email'], $assunto, $texto, 'homologacao', $extra);

        $h['envios'][] = [
            'tipo' => $tipo,
            'em' => date('Y-m-d H:i:s'),
            'por' => $autor,
            'whatsapp' => ['id' => $wpp['id'], 'status' => $wpp['status'], 'link' => $wpp['link_whatsapp']],
            'email' => ['id' => $eml['id'], 'status' => $eml['status']],
        ];
        $chegou = $wpp['status'] !== 'SEM_DESTINO' || $eml['status'] !== 'SEM_DESTINO';
        if ($chegou && $h['status'] === 'agendado' && $tipo !== 'cancelamento') $h['status'] = 'enviado';
    }

    /** E-mail para o RH (quem pediu, ou VB_EMAIL_RH) quando o funcionário agenda, altera ou cancela. */
    private function avisarRh(array $h, string $acao, string $anterior): void
    {
        $destino = (string)($h['criado_por'] ?? '');
        if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) $destino = (string)(getenv('VB_EMAIL_RH') ?: '');
        if (!filter_var($destino, FILTER_VALIDATE_EMAIL)) return;
        $ts = strtotime($h['data_hora']);
        $quando = date('d/m/Y \à\s H:i', $ts);
        $assunto = ['agendou' => 'Homologação agendada: ', 'alterou' => 'Homologação alterada: ', 'cancelou' => 'Homologação cancelada: '][$acao] . $h['colaborador_nome'] . ' - ' . $quando;
        $texto = "{$h['colaborador_nome']} (matrícula {$h['matricula']}) {$acao} a homologação no sindicato pelo Portal do Colaborador.\n\n"
            . ($acao === 'alterou' ? 'Data anterior: ' . date('d/m/Y \à\s H:i', strtotime($anterior)) . "\n" : '')
            . (!empty($h['motivo_alteracao']) && $acao === 'cancelou' ? "Motivo: {$h['motivo_alteracao']}\n" : '')
            . "Quando: {$quando}\nSindicato: {$h['sindicato']}"
            . (!empty($h['local']) ? "\nLocal: {$h['local']}" : '')
            . (!empty($h['link']) ? "\nLink para acessar: {$h['link']}" : '')
            . "\n\nO agendamento está no Painel do RH > Desligamentos > Homologação sindical.";
        $this->email->enviar((int)$h['colaborador_id'], $h['colaborador_nome'], $destino, $assunto, $texto, 'homologacao_rh', ['homologacao_id' => $h['id'], 'evento' => $acao . '_colaborador']);
    }

    private function mensagem(array $h, string $tipo): array
    {
        $nome = explode(' ', trim($h['colaborador_nome']))[0];
        $fecho = "\n\nEm caso de dúvida ou se não puder comparecer, fale com o RH da Vila Boa Construções.";
        $docs = !empty($h['documentos']) ? "\n\n📄 Leve os documentos:\n" . implode("\n", array_map(fn($d) => "• {$d}", $h['documentos'])) : '';
        $obs = !empty($h['observacoes']) ? "\n\nℹ️ Observações: {$h['observacoes']}" : '';

        // Ainda sem data: pedido para o funcionário agendar pelo portal
        if (empty($h['data_hora'])) {
            $portal = getenv('VB_PORTAL_URL') ?: '';
            $sind = !empty($h['sindicato']) ? " ({$h['sindicato']}" . (!empty($h['local']) ? " - {$h['local']}" : '') . ')' : '';
            $comoFazer = "Combine o dia e o horário com o sindicato{$sind} e registre o agendamento no Portal do Colaborador"
                . ($portal ? " ({$portal})" : '') . ', no aviso "Agende sua homologação".';
            switch ($tipo) {
                case 'cancelamento':
                    $motivo = !empty($h['motivo_alteracao']) ? "\nMotivo: {$h['motivo_alteracao']}" : '';
                    return ['Homologação no sindicato: pedido cancelado',
                        "Olá, {$nome}! O pedido para agendar a sua homologação no sindicato foi CANCELADO.{$motivo}\n\nSe tiver dúvida, fale com o RH da Vila Boa Construções."];
                case 'cobranca':
                    return ['Lembrete: agende sua homologação no sindicato',
                        "Olá, {$nome}! Ainda não recebemos o agendamento da sua homologação no sindicato.\n\n{$comoFazer}{$docs}{$obs}{$fecho}"];
                default:
                    return ['Agende sua homologação no sindicato',
                        "Olá, {$nome}! Para concluir o seu desligamento da Vila Boa Construções, você precisa fazer a homologação no sindicato.\n\n{$comoFazer}{$docs}{$obs}{$fecho}"];
            }
        }

        $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
        $ts = strtotime($h['data_hora']);
        $quando = $dias[(int)date('w', $ts)] . ', ' . date('d/m/Y', $ts) . ' às ' . date('H:i', $ts);
        $onde = $h['sindicato'] . (!empty($h['local']) ? " ({$h['local']})" : '');

        $detalhes = "📅 Quando: {$quando}\n📍 Onde: {$onde}";
        if (!empty($h['link'])) $detalhes .= "\n💻 Link para entrar: {$h['link']}";
        $detalhes .= $docs . $obs;

        switch ($tipo) {
            case 'lembrete':
                return ['Lembrete: homologação no sindicato - ' . date('d/m/Y \à\s H:i', $ts),
                    "Olá, {$nome}! Lembrete da sua homologação sindical:\n\n{$detalhes}{$fecho}"];
            case 'confirmacao':
                return ['Homologação no sindicato registrada - ' . date('d/m/Y \à\s H:i', $ts),
                    "Olá, {$nome}! Recebemos o agendamento da sua homologação sindical. O RH da Vila Boa Construções estará presente na data e horário:\n\n{$detalhes}{$fecho}"];
            case 'remarcacao':
                $motivo = !empty($h['motivo_alteracao']) ? "\nMotivo: {$h['motivo_alteracao']}" : '';
                return ['Homologação remarcada - ' . date('d/m/Y \à\s H:i', $ts),
                    "Olá, {$nome}! Sua homologação sindical foi REMARCADA.{$motivo}\n\nNova data:\n\n{$detalhes}{$fecho}"];
            case 'cancelamento':
                $motivo = !empty($h['motivo_alteracao']) ? "\nMotivo: {$h['motivo_alteracao']}" : '';
                return ['Homologação cancelada',
                    "Olá, {$nome}! O agendamento da sua homologação sindical de {$quando} ({$onde}) foi CANCELADO.{$motivo}\n\nO RH entrará em contato para combinar uma nova data."];
            case 'reenvio':
                return ['Sua homologação no sindicato - ' . date('d/m/Y \à\s H:i', $ts),
                    "Olá, {$nome}! Reenviamos os dados da sua homologação sindical:\n\n{$detalhes}{$fecho}"];
            default:
                return ['Homologação no sindicato agendada - ' . date('d/m/Y \à\s H:i', $ts),
                    "Olá, {$nome}! Sua homologação sindical foi agendada. Ela é necessária para concluir o seu desligamento da Vila Boa Construções.\n\n{$detalhes}{$fecho}"];
        }
    }

    private function colaboradorPorMatricula(string $matricula): ?array
    {
        foreach ($this->colaboradores->getAll() as $c) {
            if ($c['matricula'] === $matricula) return $c;
        }
        return null;
    }

    private function todos(): array
    {
        if (!file_exists($this->arquivo)) return [];
        $dados = json_decode((string)file_get_contents($this->arquivo), true);
        return is_array($dados) ? $dados : [];
    }

    /** Lê, altera e grava sob trava, para dois acessos (RH, colaborador e cron) não se atropelarem. */
    private function transacao(callable $fn): void
    {
        $lock = fopen($this->arquivo . '.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            $lista = $this->todos();
            $fn($lista);
            file_put_contents($this->arquivo, json_encode(array_values($lista), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
