<?php

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// Cabeçalhos de Segurança da Informação & Proteção de Dados (OWASP & LGPD)
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Se não for rota da API, tenta servir arquivos estáticos ou o frontend Vue (SPA)
$apiPos = strpos($requestUri, '/api');
if ($apiPos === false) {
    $subPath = preg_replace('#^.*/(assets|img)/#', '/$1/', $requestUri);
    $filePath = __DIR__ . $subPath;
    if ($requestUri !== '/' && file_exists($filePath) && is_file($filePath)) {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mimes = ['css'=>'text/css','js'=>'application/javascript','png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','svg'=>'image/svg+xml','ico'=>'image/x-icon','woff'=>'font/woff','woff2'=>'font/woff2'];
        if (isset($mimes[$ext])) header('Content-Type: ' . $mimes[$ext]);
        readfile($filePath);
        exit;
    }

    $spaIndex = __DIR__ . '/index.html';
    if (file_exists($spaIndex)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($spaIndex);
        exit;
    }
}

// Todas as rotas /api respondem em JSON
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/dados_iniciais.php';
prepararDadosIniciais();
require_once __DIR__ . '/../database/Banco.php';
require_once __DIR__ . '/../services/ColaboradorService.php';
require_once __DIR__ . '/../services/PermissaoService.php';
require_once __DIR__ . '/../services/HoleriteService.php';
require_once __DIR__ . '/../services/EpiService.php';
require_once __DIR__ . '/../services/WhatsAppNotificationService.php';
require_once __DIR__ . '/../services/EmpresaService.php';
require_once __DIR__ . '/../services/HomologacaoService.php';
require_once __DIR__ . '/../services/DesligamentoService.php';
require_once __DIR__ . '/../services/EscalaFolgaService.php';
require_once __DIR__ . '/../services/UsuariosRhService.php';
require_once __DIR__ . '/../controllers/FeriasController.php';
require_once __DIR__ . '/../controllers/ChamadosController.php';
require_once __DIR__ . '/../controllers/CadernosController.php';
require_once __DIR__ . '/../controllers/ComunicadosController.php';
require_once __DIR__ . '/../controllers/AcademiaController.php';
require_once __DIR__ . '/../controllers/PontoController.php';
require_once __DIR__ . '/../controllers/RhController.php';

use App\Database\Banco;
use App\Services\ColaboradorService;
use App\Services\PermissaoService;
use App\Services\HoleriteService;
use App\Services\EpiService;
use App\Services\WhatsAppNotificationService;
use App\Services\EmpresaService;
use App\Services\HomologacaoService;
use App\Services\DesligamentoService;
use App\Services\EscalaFolgaService;
use App\Services\UsuariosRhService;
use App\Controllers\FeriasController;
use App\Controllers\ChamadosController;
use App\Controllers\CadernosController;
use App\Controllers\ComunicadosController;
use App\Controllers\AcademiaController;
use App\Controllers\PontoController;
use App\Controllers\RhController;

$colaboradorService = new ColaboradorService();
$permissaoService = new PermissaoService(Banco::conexao());
$holeriteService = new HoleriteService();
$epiService = new EpiService();
$whatsAppService = new WhatsAppNotificationService();
$homologacaoService = new HomologacaoService($colaboradorService);
$desligamentoService = new DesligamentoService($colaboradorService);
$escalaFolgaService = new EscalaFolgaService();
$usuariosRhService = new UsuariosRhService(Banco::conexao(), $permissaoService);
$feriasController = new FeriasController();
$chamadosController = new ChamadosController();
$cadernosController = new CadernosController();
$comunicadosController = new ComunicadosController();
$academiaController = new AcademiaController($cadernosController);
$pontoController = new PontoController();
$rhController = new RhController($colaboradorService, $holeriteService, $pontoController, $cadernosController, $academiaController, $epiService, $comunicadosController);

$tentativasSegurancaFile = dirname(__DIR__) . '/data/tentativas_seguranca.json';

// Confirmação de login por token enviado ao celular.
// Enquanto a infra não libera o serviço de envio, vale um código fixo para todos (TOKEN_FIXO).
// Quando o envio real existir, troque a validação em /login/token/validar.
const TOKEN_SMS_ATIVO = true;
const TOKEN_FIXO = '123456';

// Usuários de demonstração do Painel do RH (/admin): todos com a mesma senha de teste.
// Desligue (false) em produção, depois de criar os usuários reais com scripts/criar_usuario_admin.php.
const ADMIN_DEMO_ATIVO = true;
const ADMIN_SENHA_DEMO = 'VilaBoa@2026';

// Perguntas de segurança (alternativa "não tenho acesso ao celular"). Desativadas por enquanto.
const PERGUNTAS_SEGURANCA_ATIVAS = false;

/** Login concluído: entrega o token de acesso ao portal (válido por 30 dias). */
function responderAcessoLiberado(array $colaborador, PermissaoService $permissaoService): void
{
    registrarAuditoriaLgpd('LOGIN_AUTENTICADO', $colaborador['matricula'], ['id' => $colaborador['id']]);
    $authToken = gerarToken([
        'etapa' => 'autenticado',
        'colaborador_id' => $colaborador['id'],
        'matricula' => $colaborador['matricula'],
        'nome' => $colaborador['nome']
    ], 86400 * 30);

    echo json_encode([
        'sucesso' => true,
        'mensagem' => 'Acesso liberado!',
        'auth_token' => $authToken,
        'colaborador' => [
            'id' => $colaborador['id'],
            'nome' => $colaborador['nome'],
            'matricula' => $colaborador['matricula'],
            'cpf' => $colaborador['cpf_formatado'],
            'cargo' => $colaborador['cargo'],
            'departamento' => $colaborador['departamento'],
            'empresa' => EmpresaService::doColaborador($colaborador),
            'empresa_logo' => EmpresaService::versaoDoLogo(EmpresaService::doColaborador($colaborador)),
            'telefone_atual' => $colaborador['telefone_atual'],
            'telefone_confirmado_em' => $colaborador['telefone_confirmado_em'],
            'permissoes' => $permissaoService->matrizDoColaborador($colaborador),
            'menus' => $permissaoService->menusDoColaborador($colaborador)
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Resposta de identidade validada: libera o passo obrigatório de confirmação do telefone. */
function responderIdentidadeValidada(array $colaborador): void
{
    $phoneToken = gerarToken([
        'etapa' => 'confirmacao_telefone',
        'colaborador_id' => $colaborador['id']
    ], 900);

    echo json_encode([
        'sucesso' => true,
        'etapa_necessaria' => 'confirmacao_telefone',
        'phone_token' => $phoneToken,
        'mensagem' => 'Identidade validada com sucesso!',
        'colaborador' => [
            'id' => $colaborador['id'],
            'nome' => $colaborador['nome'],
            'telefone_atual' => $colaborador['telefone_atual'],
            'telefone_confirmado_em' => $colaborador['telefone_confirmado_em']
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function getTentativasSeguranca(string $file): array {
    if (!file_exists($file)) return [];
    $data = json_decode(file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function salvarTentativasSeguranca(string $file, array $data): void {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

// Normaliza o path da rota removendo prefixos
$route = preg_replace('#^/index\.php#', '', $requestUri);
if ($apiPos !== false) {
    $route = substr($requestUri, $apiPos + 4);
} else {
    $route = preg_replace('#^/api#', '', $route);
}
if ($route === '' || $route === '/') {
    $route = '/';
}

$method = $_SERVER['REQUEST_METHOD'];
$body = json_decode(file_get_contents('php://input'), true) ?? [];

// Chave Secreta Criptográfica (compatível com variável de ambiente .env em produção)
function getSecretKey(): string {
    return getenv('APP_SECRET') ?: 'VILA_BOA_SECRET_KEY_2026';
}

// Trilha de Auditoria e Accountability conforme Art. 46 e 48 da LGPD
function registrarAuditoriaLgpd(string $acao, ?string $matricula = null, array $detalhes = []): void {
    $logFile = dirname(__DIR__) . '/data/auditoria_lgpd.log';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    }
    $registro = [
        'timestamp' => date('c'),
        'acao' => $acao,
        'matricula' => $matricula,
        'ip' => $ip,
        'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'Desconhecido', 0, 160),
        'detalhes' => $detalhes
    ];
    @file_put_contents($logFile, json_encode($registro, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND | LOCK_EX);
}

// Helper para gerar token de autenticação assinado HMAC-SHA256
function gerarToken(array $payload, int $ttl = 86400): string {
    $payload['exp'] = time() + $ttl;
    $json = json_encode($payload);
    $b64 = base64_encode($json);
    $sig = hash_hmac('sha256', $b64, getSecretKey());
    return $b64 . '.' . $sig;
}

function validarToken(?string $tokenString): ?array {
    if (!$tokenString) return null;
    $tokenString = str_replace('Bearer ', '', trim($tokenString));
    $parts = explode('.', $tokenString);
    if (count($parts) !== 2) return null;

    [$b64, $sig] = $parts;
    $expectedSig = hash_hmac('sha256', $b64, getSecretKey());
    if (!hash_equals($expectedSig, $sig)) {
        return null;
    }

    $payload = json_decode(base64_decode($b64), true);
    if (!$payload || !isset($payload['exp']) || $payload['exp'] < time()) {
        return null;
    }
    return $payload;
}

function getBearerToken(): ?string {
    if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
        return $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (!empty($headers['Authorization'])) {
            return $headers['Authorization'];
        }
        if (!empty($headers['authorization'])) {
            return $headers['authorization'];
        }
    }
    return null;
}

// ==================== ROTAS DA API ====================

// 1. Informações e Mock List para facilitar testes
if ($method === 'GET' && ($route === '/' || $route === '/colaboradores-demo')) {
    $colabs = $colaboradorService->getAll();
    // Esconde dados sensíveis brutos na listagem pública de demo
    $demoList = array_map(function ($c) {
        return [
            'id' => $c['id'],
            'nome' => $c['nome'],
            'matricula' => $c['matricula'],
            'cpf' => $c['cpf_formatado'],
            'data_nascimento' => $c['data_nascimento_br'],
            'cargo' => $c['cargo'],
            'telefone_atual' => $c['telefone_atual']
        ];
    }, $colabs);

    echo json_encode([
        'status' => 'online',
        'sistema' => 'API Portal do Funcionário Vila Boa Construções',
        'versao' => '1.0.0',
        'colaboradores_para_teste' => $demoList
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

// 1.2. Validador público do certificado da Academia Vila Boa (pelo código impresso no certificado)
if ($method === 'GET' && $route === '/validar-certificado') {
    $resultado = $academiaController->validarCertificado((string)($_GET['codigo'] ?? ''));
    if (!$resultado) {
        http_response_code(404);
        echo json_encode(['valido' => false, 'erro' => 'Certificado não encontrado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode($resultado, JSON_UNESCAPED_UNICODE);
    exit;
}

// 1.1. Validador Público de Autenticidade de Holerite via QR Code (Acesso Livre para Bancos / Terceiros)
if ($method === 'GET' && $route === '/validar-holerite') {
    $id = $_GET['id'] ?? '';
    $auth = $_GET['auth'] ?? '';

    if (empty($id) && empty($auth)) {
        http_response_code(400);
        echo json_encode(['valido' => false, 'erro' => 'Identificador ou chave de autenticação não informados.']);
        exit;
    }

    $colabs = $colaboradorService->getAll();
    $holeriteEncontrado = null;
    $colaboradorDono = null;
    $pacoteEncontrado = null;

    foreach ($colabs as $c) {
        // 1. Busca por holerite individual
        // Procura do ano atual até 5 anos atrás (prazo de guarda do holerite)
        $anoAtual = (int) date('Y');
        for ($ano = $anoAtual; $ano >= $anoAtual - 5; $ano--) {
            foreach ($holeriteService->getHolerites($c['matricula'], (string) $ano) as $h) {
                if (($id && $h['id'] === $id) || ($auth && $h['autenticacao_digital'] === $auth)) {
                    $holeriteEncontrado = $h;
                    $colaboradorDono = $c;
                    break 3;
                }
            }
        }

        // 2. Busca por dossiê consolidado de 3 meses
        if ($auth && !$holeriteEncontrado) {
            try {
                $p = $holeriteService->getPacoteComprovacaoRenda($c['matricula'], 3, $c);
                if ($p['emissao']['protocolo_autenticidade'] === $auth) {
                    $pacoteEncontrado = $p;
                    $colaboradorDono = $c;
                    break;
                }
            } catch (\Throwable $e) {}
        }
    }

    // Se encontrou Dossiê de Renda Consolidado
    if ($pacoteEncontrado && $colaboradorDono) {
        $cpf = $colaboradorDono['cpf'] ?? '00000000000';
        $cpfMascarado = substr($cpf, 0, 3) . '.***.***-' . substr($cpf, -2);

        echo json_encode([
            'sucesso' => true,
            'valido' => true,
            'status' => 'AUTENTICO',
            'tipo' => 'DOSSIE_RENDA',
            'mensagem' => 'Dossiê Consolidado de Renda (3 Meses) Autêntico emitido por Vila Boa Construções e Serviços LTDA',
            'documento' => [
                'id' => $pacoteEncontrado['emissao']['protocolo_autenticidade'],
                'tipo_folha' => 'Dossiê de Comprovação de Renda (3 Meses)',
                'competencia' => $pacoteEncontrado['resumo_financeiro']['periodo_competencias'],
                'data_pagamento' => $pacoteEncontrado['emissao']['data'],
                'salario_liquido' => $pacoteEncontrado['resumo_financeiro']['media_salario_liquida'],
                'total_proventos' => $pacoteEncontrado['resumo_financeiro']['media_proventos_bruta'],
                'total_descontos' => round($pacoteEncontrado['resumo_financeiro']['media_proventos_bruta'] - $pacoteEncontrado['resumo_financeiro']['media_salario_liquida'], 2),
                'autenticacao_digital' => $pacoteEncontrado['emissao']['protocolo_autenticidade'],
                'ciencia_registrada' => true,
                'data_ciencia' => $pacoteEncontrado['emissao']['data'] . ' ' . $pacoteEncontrado['emissao']['hora'],
                'hash_ciencia' => $pacoteEncontrado['emissao']['protocolo_autenticidade']
            ],
            'colaborador' => [
                'nome' => $colaboradorDono['nome'],
                'matricula' => $colaboradorDono['matricula'],
                'cpf_mascarado' => $cpfMascarado,
                'cargo' => $colaboradorDono['cargo'],
                'departamento' => $colaboradorDono['departamento']
            ],
            'empresa' => [
                'razao_social' => 'VILA BOA CONSTRUCOES E SERVICOS LIMITADA',
                'cnpj' => '02.785.261/0001-90',
                'cidade' => 'São Bernardo do Campo - SP',
                'contato_rh' => 'dp@vilaboaconstrucoes.com.br'
            ],
            'validado_em' => date('d/m/Y \à\s H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!$holeriteEncontrado || !$colaboradorDono) {
        http_response_code(404);
        echo json_encode([
            'valido' => false,
            'status' => 'NAO_LOCALIZADO',
            'erro' => 'Documento não localizado no banco de registros oficiais da Vila Boa Construções.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cpf = $colaboradorDono['cpf'] ?? '00000000000';
    $cpfMascarado = substr($cpf, 0, 3) . '.***.***-' . substr($cpf, -2);

    echo json_encode([
        'sucesso' => true,
        'valido' => true,
        'status' => 'AUTENTICO',
        'mensagem' => 'Documento Autêntico e Válido emitido por Vila Boa Construções e Serviços LTDA',
        'documento' => [
            'id' => $holeriteEncontrado['id'],
            'tipo_folha' => $holeriteEncontrado['tipo_folha'],
            'competencia' => $holeriteEncontrado['competencia'],
            'mes_nome' => $holeriteEncontrado['mes_nome'],
            'ano' => $holeriteEncontrado['ano'],
            'data_pagamento' => $holeriteEncontrado['data_pagamento'],
            'salario_liquido' => $holeriteEncontrado['salario_liquido'],
            'total_proventos' => $holeriteEncontrado['total_proventos'],
            'total_descontos' => $holeriteEncontrado['total_descontos'],
            'autenticacao_digital' => $holeriteEncontrado['autenticacao_digital'],
            'ciencia_registrada' => $holeriteEncontrado['aceite']['confirmado'] ?? false,
            'data_ciencia' => $holeriteEncontrado['aceite']['data_hora'] ?? null,
            'hash_ciencia' => $holeriteEncontrado['aceite']['hash_comprovante'] ?? null
        ],
        'colaborador' => [
            'nome' => $colaboradorDono['nome'],
            'matricula' => $colaboradorDono['matricula'],
            'cpf_mascarado' => $cpfMascarado,
            'cargo' => $colaboradorDono['cargo'],
            'departamento' => $colaboradorDono['departamento']
        ],
        'empresa' => [
            'razao_social' => 'VILA BOA CONSTRUCOES E SERVICOS LIMITADA',
            'cnpj' => '02.785.261/0001-90',
            'cidade' => 'São Bernardo do Campo - SP',
            'contato_rh' => 'dp@vilaboaconstrucoes.com.br'
        ],
        'validado_em' => date('d/m/Y \à\s H:i:s')
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 1.1 Rota Pública de Governança e Termo de Proteção LGPD (Art. 7º e 18 da Lei 13.709/2018)
if ($method === 'GET' && $route === '/lgpd/termo') {
    echo json_encode([
        'sucesso' => true,
        'versao' => '2026.1',
        'controlador' => [
            'razao_social' => 'VILA BOA CONSTRUCOES E SERVICOS LIMITADA',
            'cnpj' => '02.785.261/0001-90',
            'cidade' => 'São Bernardo do Campo - SP',
            'canal_privacidade' => 'dpo@vilaboaconstrucoes.com.br'
        ],
        'bases_legais' => [
            'Art. 7º, II (Cumprimento de obrigação legal trabalhista - CLT Art. 464 e eSocial)',
            'Art. 7º, V (Execução do contrato de trabalho CLT)'
        ],
        'seguranca' => [
            'Criptografia HMAC-SHA256 em sessões e assinaturas',
            'Mascaramento de dados sensíveis na validação pública de holerites',
            'Trilha de auditoria rastreável com IP e timestamp'
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2.1. Validação do token recebido no celular (alternativa às perguntas de segurança)
if ($method === 'POST' && $route === '/login/token/validar') {
    if (!TOKEN_SMS_ATIVO) {
        http_response_code(503);
        echo json_encode(['erro' => 'A confirmação por token ainda não está disponível. Responda às perguntas de segurança.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $sessao = validarToken($body['temp_token'] ?? '');
    if (!$sessao || ($sessao['etapa'] ?? '') !== 'token_sms') {
        http_response_code(401);
        echo json_encode(['erro' => 'Sessão expirada. Faça login novamente.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Código fixo até a infra liberar o serviço de envio por SMS/WhatsApp
    if (!hash_equals(TOKEN_FIXO, preg_replace('/\D/', '', (string)($body['codigo'] ?? '')))) {
        registrarAuditoriaLgpd('LOGIN_TOKEN_INVALIDO', null, ['colaborador_id' => $sessao['colaborador_id']]);
        http_response_code(400);
        echo json_encode(['erro' => 'Código incorreto. Confira e digite de novo.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $colaborador = $colaboradorService->findById((int)$sessao['colaborador_id']);
    if (!$colaborador) {
        http_response_code(404);
        echo json_encode(['erro' => 'Colaborador não encontrado.']);
        exit;
    }
    registrarAuditoriaLgpd('LOGIN_TOKEN_VALIDADO', $colaborador['matricula']);
    responderAcessoLiberado($colaborador, $permissaoService);
}

// 2. Passo 1: Login com CPF + Data de Nascimento
if ($method === 'POST' && $route === '/login') {
    $cpf = $body['cpf'] ?? '';
    $dataNascimento = $body['data_nascimento'] ?? '';

    if (empty($cpf) || empty($dataNascimento)) {
        http_response_code(400);
        echo json_encode(['erro' => 'CPF e Data de Nascimento são obrigatórios.']);
        exit;
    }

    // Verifica se há bloqueio temporário ativo neste CPF (a partir de 3 erros prévios)
    $chaveLogin = 'login_' . preg_replace('/\D/', '', $cpf);
    $tentativas = getTentativasSeguranca($tentativasSegurancaFile);
    $registroLogin = $tentativas[$chaveLogin] ?? null;

    if ($registroLogin && isset($registroLogin['bloqueado_ate']) && $registroLogin['bloqueado_ate'] > time()) {
        $segundosRestantes = $registroLogin['bloqueado_ate'] - time();
        http_response_code(429);
        echo json_encode([
            'sucesso' => false,
            'bloqueado' => true,
            'segundos_restantes' => $segundosRestantes,
            'erro' => "Acesso temporariamente bloqueado após 3 erros consecutivos. Aguarde {$segundosRestantes} segundos para tentar novamente."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $colaborador = $colaboradorService->autenticar($cpf, $dataNascimento);

    if (!$colaborador) {
        $errosLogin = ($registroLogin['erros'] ?? 0) + 1;
        $segundosBloqueio = 0;
        $bloqueadoAte = 0;

        // Tempo de espera APENAS a partir da 3ª tentativa errada
        if ($errosLogin >= 3) {
            $segundosBloqueio = 60; // 60 segundos de espera na 3ª vez
            $bloqueadoAte = time() + $segundosBloqueio;
            $msgErro = "Você errou os dados de acesso 3 vezes. Aguarde 60 segundos para tentar novamente.";
        } else {
            $msgErro = "CPF ou Data de Nascimento não conferem com o cadastro da Vila Boa. (Tentativa {$errosLogin} de 3)";
        }

        $tentativas[$chaveLogin] = [
            'erros' => $errosLogin,
            'bloqueado_ate' => $bloqueadoAte,
            'ultimo_erro' => date('Y-m-d H:i:s')
        ];
        salvarTentativasSeguranca($tentativasSegurancaFile, $tentativas);

        http_response_code($segundosBloqueio > 0 ? 429 : 401);
        echo json_encode([
            'sucesso' => false,
            'bloqueado' => $segundosBloqueio > 0,
            'segundos_restantes' => $segundosBloqueio,
            'erro' => $msgErro
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Colaborador inativado pelo RH não entra no portal
    if (!ColaboradorService::ativo($colaborador)) {
        registrarAuditoriaLgpd('LOGIN_COLABORADOR_INATIVO', $colaborador['matricula'] ?? null);
        http_response_code(403);
        echo json_encode(['sucesso' => false, 'erro' => 'Seu acesso ao portal está desativado. Procure o RH.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Login com sucesso: limpa contador de erros da primeira etapa
    if (isset($tentativas[$chaveLogin])) {
        unset($tentativas[$chaveLogin]);
        salvarTentativasSeguranca($tentativasSegurancaFile, $tentativas);
    }

    // Verifica se este colaborador está atualmente bloqueado por tentativas erradas
    $tentativas = getTentativasSeguranca($tentativasSegurancaFile);
    $registroTentativa = $tentativas[(string)$colaborador['id']] ?? null;
    $ultimoTipoPergunta = $registroTentativa['ultimo_tipo_pergunta'] ?? null;

    if ($registroTentativa && isset($registroTentativa['bloqueado_ate']) && $registroTentativa['bloqueado_ate'] > time()) {
        $segundosRestantes = $registroTentativa['bloqueado_ate'] - time();
        
        // Garante que uma nova validação seja sorteada mesmo se tentar logar durante o bloqueio
        $novaPergunta = $colaboradorService->gerarPerguntaSeguranca($colaborador, $ultimoTipoPergunta);
        $tempToken = gerarToken([
            'etapa' => 'seguranca',
            'colaborador_id' => $colaborador['id'],
            'tipo_pergunta' => $novaPergunta['tipo'],
            'resposta_hash' => $novaPergunta['resposta_esperada_hash']
        ], 600);

        http_response_code(429);
        echo json_encode([
            'sucesso' => false,
            'bloqueado' => true,
            'segundos_restantes' => $segundosRestantes,
            'tentativas_erradas' => $registroTentativa['erros'] ?? 1,
            'erro' => "Tentativa temporariamente bloqueada por resposta incorreta anterior. Aguarde {$segundosRestantes} segundos.",
            'temp_token' => $tempToken,
            'colaborador' => [
                'id' => $colaborador['id'],
                'primeiro_nome' => explode(' ', $colaborador['nome'])[0],
                'matricula' => $colaborador['matricula'],
            ],
            'pergunta' => [
                'tipo' => $novaPergunta['tipo'],
                'enunciado' => $novaPergunta['enunciado'],
                'dica' => $novaPergunta['dica'],
                'opcoes' => $novaPergunta['opcoes'],
                'resposta_hash' => $novaPergunta['resposta_esperada_hash']
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Sorteia pergunta de segurança
    registrarAuditoriaLgpd('LOGIN_ETAPA1_SUCESSO', $colaborador['matricula']);
    // Gera o desafio de segurança (pergunta aleatória diferente da última se houver)
    $pergunta = $colaboradorService->gerarPerguntaSeguranca($colaborador, $ultimoTipoPergunta);

    // Token temporário para a fase de segurança (válido por 10 minutos)
    $tempToken = gerarToken([
        'etapa' => 'seguranca',
        'colaborador_id' => $colaborador['id'],
        'tipo_pergunta' => $pergunta['tipo'],
        'resposta_hash' => $pergunta['resposta_esperada_hash']
    ], 600);

    $telefoneDigitos = preg_replace('/\D/', '', $colaborador['telefone_atual'] ?? '');

    echo json_encode([
        'sucesso' => true,
        'etapa_necessaria' => 'verificacao_seguranca',
        'temp_token' => $tempToken,
        'perguntas_ativas' => PERGUNTAS_SEGURANCA_ATIVAS,
        // Fluxo com token: 1º confirma o telefone, 2º recebe o código nele
        'phone_token' => TOKEN_SMS_ATIVO ? gerarToken(['etapa' => 'confirmacao_telefone', 'colaborador_id' => $colaborador['id']], 900) : null,
        'telefone' => [
            'telefone_atual' => $colaborador['telefone_atual'],
            'telefone_confirmado_em' => $colaborador['telefone_confirmado_em']
        ],
        'token_sms' => [
            'ativo' => TOKEN_SMS_ATIVO,
            'telefone_mascarado' => $telefoneDigitos ? '(**) *****-' . substr($telefoneDigitos, -4) : null
        ],
        'colaborador' => [
            'id' => $colaborador['id'],
            'primeiro_nome' => explode(' ', $colaborador['nome'])[0],
            'matricula' => $colaborador['matricula'],
        ],
        'pergunta' => [
            'tipo' => $pergunta['tipo'],
            'enunciado' => $pergunta['enunciado'],
            'dica' => $pergunta['dica'],
            'opcoes' => $pergunta['opcoes'],
            'resposta_hash' => $pergunta['resposta_esperada_hash']
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Passo 2: Verificação do dado pessoal aleatório
if ($method === 'POST' && $route === '/verify-security') {
    if (!PERGUNTAS_SEGURANCA_ATIVAS) {
        http_response_code(403);
        echo json_encode(['erro' => 'A confirmação por perguntas está desativada. Use o código recebido no celular.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $tempToken = $body['temp_token'] ?? '';
    $resposta = $body['resposta'] ?? '';
    $respostaHash = $body['resposta_hash'] ?? '';

    $sessao = validarToken($tempToken);
    if (!$sessao || ($sessao['etapa'] ?? '') !== 'seguranca') {
        http_response_code(403);
        echo json_encode(['erro' => 'Sessão de verificação expirada ou inválida. Faça login novamente.']);
        exit;
    }

    $colaboradorId = (int)$sessao['colaborador_id'];
    $hashEsperado = $sessao['resposta_hash'] ?? $respostaHash;
    $tipoPerguntaAtual = $sessao['tipo_pergunta'] ?? null;

    // 1. Verifica se está atualmente em período de bloqueio
    $tentativas = getTentativasSeguranca($tentativasSegurancaFile);
    $registroTentativa = $tentativas[(string)$colaboradorId] ?? null;

    if ($registroTentativa && isset($registroTentativa['bloqueado_ate']) && $registroTentativa['bloqueado_ate'] > time()) {
        $segundosRestantes = $registroTentativa['bloqueado_ate'] - time();
        http_response_code(429);
        echo json_encode([
            'sucesso' => false,
            'bloqueado' => true,
            'segundos_restantes' => $segundosRestantes,
            'tentativas_erradas' => $registroTentativa['erros'] ?? 1,
            'erro' => "Tentativa temporariamente bloqueada. Aguarde {$segundosRestantes} segundos para tentar novamente."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. Valida a resposta informada
    if (!$colaboradorService->validarRespostaSeguranca($resposta, $hashEsperado)) {
        $erros = ($registroTentativa['erros'] ?? 0) + 1;

        // Regra solicitada: Tempo de espera APENAS a partir da 3ª vez errada
        if ($erros < 3) {
            $segundosBloqueio = 0;
            $bloqueadoAte = 0;
            if ($erros === 1) {
                $textoAviso = "Resposta incorreta (Tentativa 1 de 3). Uma nova pergunta foi sorteada.";
            } else {
                $textoAviso = "Resposta incorreta (Tentativa 2 de 3). Atenção: se errar a 3ª vez, haverá tempo de espera.";
            }
        } elseif ($erros === 3) {
            $segundosBloqueio = 60; // 1 minuto de espera na 3ª tentativa
            $bloqueadoAte = time() + $segundosBloqueio;
            $textoAviso = "Você errou 3 vezes a validação. Por segurança, aguarde 60 segundos para responder novamente.";
        } else {
            $segundosBloqueio = 300; // 5 minutos a partir da 4ª
            $bloqueadoAte = time() + $segundosBloqueio;
            $textoAviso = "Acesso temporariamente bloqueado por excesso de tentativas. Aguarde 5 minutos para responder.";
        }

        // Sorteia obrigatoriamente uma NOVA validação diferente da que acabou de ser errada
        $colaborador = $colaboradorService->findById($colaboradorId);
        $novaPergunta = $colaborador ? $colaboradorService->gerarPerguntaSeguranca($colaborador, $tipoPerguntaAtual) : null;
        
        $novoTempToken = null;
        if ($novaPergunta) {
            $novoTempToken = gerarToken([
                'etapa' => 'seguranca',
                'colaborador_id' => $colaboradorId,
                'tipo_pergunta' => $novaPergunta['tipo'],
                'resposta_hash' => $novaPergunta['resposta_esperada_hash']
            ], 600);
        }

        $tentativas[(string)$colaboradorId] = [
            'colaborador_id' => $colaboradorId,
            'erros' => $erros,
            'bloqueado_ate' => $bloqueadoAte,
            'ultimo_erro' => date('Y-m-d H:i:s'),
            'ultimo_tipo_pergunta' => $novaPergunta['tipo'] ?? null
        ];
        salvarTentativasSeguranca($tentativasSegurancaFile, $tentativas);

        http_response_code($segundosBloqueio > 0 ? 429 : 400);
        echo json_encode([
            'sucesso' => false,
            'bloqueado' => $segundosBloqueio > 0,
            'segundos_restantes' => $segundosBloqueio,
            'tentativas_erradas' => $erros,
            'erro' => $textoAviso,
            'temp_token' => $novoTempToken,
            'nova_pergunta' => $novaPergunta ? [
                'tipo' => $novaPergunta['tipo'],
                'enunciado' => $novaPergunta['enunciado'],
                'dica' => $novaPergunta['dica'],
                'opcoes' => $novaPergunta['opcoes'],
                'resposta_hash' => $novaPergunta['resposta_esperada_hash']
            ] : null
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Se acertou: limpa o histórico de erros do colaborador
    if (isset($tentativas[(string)$colaboradorId])) {
        unset($tentativas[(string)$colaboradorId]);
        salvarTentativasSeguranca($tentativasSegurancaFile, $tentativas);
    }

    $colaborador = $colaboradorService->findById($colaboradorId);
    if (!$colaborador) {
        http_response_code(404);
        echo json_encode(['erro' => 'Colaborador não encontrado.']);
        exit;
    }

    // Libera o passo OBRIGATÓRIO de telefone
    responderIdentidadeValidada($colaborador);
}

// 4. Passo 3: OBJETIVO PRIMÁRIO - Confirmação/Atualização do Telefone
if ($method === 'POST' && $route === '/confirm-phone') {
    $phoneToken = $body['phone_token'] ?? '';
    $telefone = trim($body['telefone'] ?? '');

    $sessao = validarToken($phoneToken);
    if (!$sessao || ($sessao['etapa'] ?? '') !== 'confirmacao_telefone') {
        http_response_code(403);
        echo json_encode(['erro' => 'Autorização expirada para confirmação de contato.']);
        exit;
    }

    $digitos = preg_replace('/\D/', '', $telefone);
    if (strlen($digitos) < 10 || strlen($digitos) > 11) {
        http_response_code(400);
        echo json_encode(['erro' => 'Número de telefone inválido. Informe DDD + 8 ou 9 dígitos.']);
        exit;
    }

    $colaboradorId = (int)$sessao['colaborador_id'];
    $colaboradorAtual = $colaboradorService->findById($colaboradorId);

    // Número diferente do cadastro: abre solicitação para o líder concluir e mantém o número atual
    $solicitacaoTelefone = null;
    if ($colaboradorAtual && $digitos !== preg_replace('/\D/', '', $colaboradorAtual['telefone_atual'] ?? '')) {
        $solicitacaoTelefone = $colaboradorService->solicitarAlteracaoTelefone($colaboradorAtual, $telefone);
        registrarAuditoriaLgpd('TELEFONE_ALTERACAO_SOLICITADA', $colaboradorAtual['matricula'], ['protocolo' => $solicitacaoTelefone['protocolo']]);
        $telefone = $colaboradorAtual['telefone_atual'];
    }

    $colaboradorAtualizado = $colaboradorService->confirmarTelefone($colaboradorId, $telefone);

    if (!$colaboradorAtualizado) {
        http_response_code(500);
        echo json_encode(['erro' => 'Não foi possível atualizar o telefone. Tente novamente.']);
        exit;
    }

    if (TOKEN_SMS_ATIVO) {
        // Próximo passo: código enviado para o telefone que acabou de ser confirmado
        $digitos = preg_replace('/\D/', '', $colaboradorAtualizado['telefone_atual'] ?? '');
        echo json_encode([
            'sucesso' => true,
            'etapa_necessaria' => 'token',
            'alteracao_telefone' => $solicitacaoTelefone ? ['protocolo' => $solicitacaoTelefone['protocolo'], 'telefone_novo' => $solicitacaoTelefone['telefone_novo']] : null,
            'temp_token' => gerarToken(['etapa' => 'token_sms', 'colaborador_id' => $colaboradorAtualizado['id']], 600),
            'perguntas_ativas' => PERGUNTAS_SEGURANCA_ATIVAS,
            'token_sms' => [
                'ativo' => true,
                'telefone_mascarado' => $digitos ? '(**) *****-' . substr($digitos, -4) : null
            ],
            'colaborador' => [
                'id' => $colaboradorAtualizado['id'],
                'primeiro_nome' => explode(' ', $colaboradorAtualizado['nome'])[0]
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    responderAcessoLiberado($colaboradorAtualizado, $permissaoService);
}

/** Interrompe com 403 quando o perfil não tem a ação na tela (mesma regra do sistema Vila Boa). */
function exigirPermissao(array $matriz, string $tela, string $acao): void
{
    if (!PermissaoService::pode($matriz, $tela, $acao)) {
        http_response_code(403);
        echo json_encode(['sucesso' => false, 'erro' => 'Você não tem permissão para executar esta ação.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ============================================================================
// PAINEL DO RH (/admin): login próprio por e-mail e senha, separado do colaborador
// ============================================================================
// Logo da empresa: imagem pública, servida sem login para poder usar em <img>
if ($method === 'GET' && $route === '/empresas/logo') {
    $logo = EmpresaService::caminhoDoLogo($_GET['nome'] ?? '');
    if (!$logo) {
        http_response_code(404);
        echo json_encode(['erro' => 'Logo não encontrado.']);
        exit;
    }
    header('Content-Type: ' . (mime_content_type($logo) ?: 'image/png'));
    header('Cache-Control: public, max-age=86400');
    header('Content-Length: ' . filesize($logo));
    readfile($logo);
    exit;
}

// Capa de caderno: imagem sem dado pessoal, servida sem login para poder usar em <img>
if ($method === 'GET' && $route === '/cadernos/capa') {
    $capa = $cadernosController->caminhoDaCapa($_GET['nome'] ?? '');
    if (!$capa) {
        http_response_code(404);
        echo json_encode(['erro' => 'Capa não encontrada.']);
        exit;
    }
    header('Content-Type: ' . (mime_content_type($capa) ?: 'image/jpeg'));
    header('Cache-Control: public, max-age=86400');
    header('Content-Length: ' . filesize($capa));
    readfile($capa);
    exit;
}

// Capa de trilha da Academia: imagem sem dado pessoal, servida sem login para poder usar em <img>
if ($method === 'GET' && $route === '/academia/capa') {
    $capa = $academiaController->caminhoDaCapa((string)($_GET['id'] ?? ''));
    if (!$capa) {
        http_response_code(404);
        echo json_encode(['erro' => 'Capa não encontrada.']);
        exit;
    }
    header('Content-Type: ' . (mime_content_type($capa) ?: 'image/jpeg'));
    header('Cache-Control: public, max-age=86400');
    header('Content-Length: ' . filesize($capa));
    readfile($capa);
    exit;
}

if ($method === 'GET' && $route === '/admin/usuarios-demo') {
    if (!ADMIN_DEMO_ATIVO) {
        echo json_encode(['usuarios_para_teste' => []]);
        exit;
    }
    $demo = [];
    foreach (Banco::conexao()->buscar('users') as $u) {
        if (!PermissaoService::ativo($u)) continue;
        $perfis = array_map(fn($r) => (int)$r['role_id'], Banco::conexao()->buscar('users_roles', ['user_id' => $u['id']]));
        $nomesPerfis = array_column(Banco::conexao()->buscar('roles', ['id' => $perfis ?: [0]]), 'nome');
        $demo[] = ['nome' => $u['name'], 'email' => $u['email'], 'perfil' => implode(', ', $nomesPerfis)];
    }
    echo json_encode(['senha' => ADMIN_SENHA_DEMO, 'usuarios_para_teste' => $demo], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && $route === '/admin/login') {
    $email = trim($body['email'] ?? '');
    $senha = (string)($body['senha'] ?? '');
    $chaveTentativa = 'admin:' . mb_strtolower($email);
    $tentativas = getTentativasSeguranca($tentativasSegurancaFile);
    $registro = $tentativas[$chaveTentativa] ?? ['erros' => 0, 'bloqueado_ate' => 0];

    if (($registro['bloqueado_ate'] ?? 0) > time()) {
        http_response_code(429);
        echo json_encode(['erro' => 'Muitas tentativas. Tente de novo em alguns minutos.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $usuario = $email !== '' ? $permissaoService->usuarioPorEmail($email) : null;
    if (!$usuario || empty($usuario['password']) || !password_verify($senha, $usuario['password'])) {
        $registro['erros'] = ($registro['erros'] ?? 0) + 1;
        if ($registro['erros'] >= 5) {
            $registro = ['erros' => 0, 'bloqueado_ate' => time() + 300];
        }
        $tentativas[$chaveTentativa] = $registro;
        salvarTentativasSeguranca($tentativasSegurancaFile, $tentativas);
        registrarAuditoriaLgpd('ADMIN_LOGIN_FALHOU', null, ['email' => $email]);
        http_response_code(401);
        echo json_encode(['erro' => 'E-mail ou senha incorretos.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    unset($tentativas[$chaveTentativa]);
    salvarTentativasSeguranca($tentativasSegurancaFile, $tentativas);

    if (!PermissaoService::ativo($usuario)) {
        registrarAuditoriaLgpd('ADMIN_LOGIN_DESATIVADO', null, ['email' => $usuario['email']]);
        http_response_code(403);
        echo json_encode(['erro' => 'Seu usuário está desativado. Fale com o administrador do painel.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $permissaoService->garantirTelasNovas();
    $menus = $permissaoService->menusDoUsuario((int)$usuario['id']);
    if (!$menus) {
        http_response_code(403);
        echo json_encode(['erro' => 'Seu usuário não tem acesso ao Painel do RH.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Empresas que ele pode escolher no painel (com mais de uma, escolhe antes de entrar)
    $empresasRh = EmpresaService::doUsuarioRh($usuario);
    if (!$empresasRh) {
        http_response_code(403);
        echo json_encode(['erro' => 'Seu usuário não tem acesso a nenhuma empresa.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    registrarAuditoriaLgpd('ADMIN_LOGIN', null, ['email' => $usuario['email']]);
    echo json_encode([
        'sucesso' => true,
        'admin_token' => gerarToken(['etapa' => 'admin', 'user_id' => (int)$usuario['id']], 43200),
        'usuario' => [
            'id' => (int)$usuario['id'],
            'nome' => $usuario['name'],
            'email' => $usuario['email'],
            'permissoes' => $permissaoService->matrizDoUsuario((int)$usuario['id']),
            'menus' => $menus,
            'empresas' => $empresasRh
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (str_starts_with($route, '/admin/') || str_starts_with($route, '/rh/')) {
    $sessaoAdmin = validarToken(getBearerToken());
    $usuarioAdmin = ($sessaoAdmin && ($sessaoAdmin['etapa'] ?? '') === 'admin')
        ? $permissaoService->usuarioPorId((int)$sessaoAdmin['user_id'])
        : null;
    if (!$usuarioAdmin || !PermissaoService::ativo($usuarioAdmin)) {
        http_response_code(401);
        echo json_encode(['erro' => $usuarioAdmin ? 'Seu usuário foi desativado.' : 'Sessão do painel expirada. Entre novamente.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $permissaoService->garantirTelasNovas();
    $permissoesLogado = $permissaoService->matrizDoUsuario((int)$usuarioAdmin['id']);

    // ---------------- Acesso por empresa ----------------
    // Quem acessa só algumas empresas vê só os colaboradores delas (o filtro fica no ColaboradorService)
    // e só lê/grava cadernos, trilhas, comunicados e empresas delas. Itens de "todas" as empresas
    // aparecem para todos, mas só quem acessa todas as empresas cria ou altera esses itens.
    $empresasLogado = EmpresaService::nomesDoUsuarioRh($usuarioAdmin); // null = todas
    $colaboradorService->restringirEmpresas($empresasLogado);
    $empresaDoItem = fn($empresa) => ($empresa === null || $empresa === '' || $empresa === 'todas') ? 'todas' : (EmpresaService::normalizar((string)$empresa) ?? (string)$empresa);
    $podeLerEmpresa = fn($empresa) => $empresasLogado === null || $empresaDoItem($empresa) === 'todas' || in_array($empresaDoItem($empresa), $empresasLogado, true);
    $podeGravarEmpresa = fn($empresa) => $empresasLogado === null || in_array($empresaDoItem($empresa), $empresasLogado, true);
    $exigirEmpresa = function (bool $permitido, string $mensagem = 'Você não tem acesso a esta empresa.'): void {
        if (!$permitido) {
            http_response_code(403);
            echo json_encode(['sucesso' => false, 'erro' => $mensagem], JSON_UNESCAPED_UNICODE);
            exit;
        }
    };
    $exigirGravarEmpresa = fn($empresa) => $exigirEmpresa($podeGravarEmpresa($empresa), $empresaDoItem($empresa) === 'todas'
        ? 'Só quem acessa todas as empresas pode criar ou alterar itens de todas as empresas. Escolha uma empresa sua.'
        : 'Você não tem acesso a esta empresa.');
    $exigirColaborador = fn(string $matricula) => $exigirEmpresa($matricula === '' || $colaboradorService->visivel($matricula), 'Você não tem acesso a este colaborador.');
    $filtrarPorEmpresa = fn(array $itens) => $empresasLogado === null ? $itens : array_values(array_filter($itens, fn($i) => $podeLerEmpresa($i['empresa'] ?? 'todas')));
    $acharPorCampo = function (array $itens, string $campo, string $valor): ?array {
        foreach ($itens as $i) {
            if ((string)($i[$campo] ?? '') === $valor) return $i;
        }
        return null;
    };

    if ($method === 'GET' && $route === '/admin/me') {
        echo json_encode([
            'sucesso' => true,
            'usuario' => [
                'id' => (int)$usuarioAdmin['id'],
                'nome' => $usuarioAdmin['name'],
                'email' => $usuarioAdmin['email'],
                'permissoes' => $permissoesLogado,
                'menus' => $permissaoService->menusDoUsuario((int)$usuarioAdmin['id']),
                'empresas' => EmpresaService::doUsuarioRh($usuarioAdmin)
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ---------------- Usuários do painel, perfis e empresas de cada usuário ----------------
    if ($method === 'GET' && $route === '/rh/usuarios') {
        exigirPermissao($permissoesLogado, 'rh_usuarios', 'visualizar');
        echo json_encode(['sucesso' => true, 'eu' => (int)$usuarioAdmin['id']] + $usuariosRhService->painel($empresasLogado), JSON_UNESCAPED_UNICODE);
        exit;
    }
    $rotasUsuarios = [
        '/rh/usuarios' => ['editar', fn() => $usuariosRhService->salvar($body, $usuarioAdmin, $empresasLogado)],
        '/rh/usuarios/status' => ['editar', fn() => $usuariosRhService->definirAtivo((int)($body['id'] ?? 0), !empty($body['ativo']), $usuarioAdmin, $empresasLogado)],
        '/rh/usuarios/senha' => ['editar', fn() => $usuariosRhService->redefinirSenha((int)($body['id'] ?? 0), (string)($body['senha'] ?? ''), $empresasLogado)],
        '/rh/perfis' => ['perfis', fn() => $usuariosRhService->salvarPerfil($body)],
        '/rh/perfis/remover' => ['perfis', fn() => $usuariosRhService->removerPerfil((int)($body['id'] ?? 0))],
    ];
    if ($method === 'POST' && isset($rotasUsuarios[$route])) {
        [$acaoUsuarios, $executar] = $rotasUsuarios[$route];
        exigirPermissao($permissoesLogado, 'rh_usuarios', $acaoUsuarios);
        $resp = $executar();
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            // A senha nunca vai para o registro de auditoria
            registrarAuditoriaLgpd('RH_USUARIOS', $usuarioAdmin['email'], ['rota' => $route, 'id' => $resp['id'] ?? ($body['id'] ?? null)] + array_intersect_key($body, array_flip(['email', 'ativo', 'nome'])));
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Rotas do RH (cada uma exige a ação correspondente no perfil)

    // Resumo/indicadores só com as empresas, cadernos, trilhas e comunicados que o usuário acessa
    $limitarResumo = function (array $r) use ($empresasLogado, $filtrarPorEmpresa): array {
        if ($empresasLogado === null) return $r;
        foreach (['cadernos', 'trilhas', 'comunicados'] as $chave) {
            if (isset($r[$chave])) $r[$chave] = $filtrarPorEmpresa($r[$chave]);
        }
        $r['empresas'] = array_values(array_intersect($r['empresas'] ?? [], $empresasLogado));
        $r['empresas_logos'] = array_intersect_key($r['empresas_logos'] ?? [], array_flip($empresasLogado));
        return $r;
    };

    if ($method === 'GET' && $route === '/rh/resumo') {
        // O resumo alimenta as abas de acompanhamento, cadernos e ponto
        $podeAlgumaAba = PermissaoService::pode($permissoesLogado, 'rh_acompanhamento', 'visualizar')
            || PermissaoService::pode($permissoesLogado, 'rh_cadernos', 'visualizar')
            || PermissaoService::pode($permissoesLogado, 'rh_ponto', 'visualizar')
            || PermissaoService::pode($permissoesLogado, 'rh_holerites', 'visualizar');
        if (!$podeAlgumaAba) {
            exigirPermissao($permissoesLogado, 'rh_acompanhamento', 'visualizar');
        }
        echo json_encode(['sucesso' => true] + $limitarResumo($rhController->resumo($_GET['ano'] ?? date('Y'))), JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Indicadores do painel narrativo de acompanhamento (todos os módulos por colaborador)
    if ($method === 'GET' && $route === '/rh/indicadores') {
        exigirPermissao($permissoesLogado, 'rh_acompanhamento', 'visualizar');
        echo json_encode(['sucesso' => true] + $limitarResumo($rhController->indicadores($_GET['ano'] ?? date('Y'))), JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Academia Vila Boa: trilhas (quem gerencia os cadernos também gerencia as trilhas)
    $exigirTrilha = function (string $id) use ($academiaController, $acharPorCampo, $exigirGravarEmpresa): void {
        if ($id === '') return;
        $trilha = $acharPorCampo($academiaController->listarParaRh(), 'id', $id);
        if ($trilha) $exigirGravarEmpresa($trilha['empresa'] ?? 'todas');
    };
    if ($method === 'GET' && $route === '/rh/academia') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        echo json_encode(['sucesso' => true, 'trilhas' => $filtrarPorEmpresa($academiaController->listarParaRh())], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/academia') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', empty($body['id']) ? 'publicar' : 'editar');
        $exigirTrilha((string)($body['id'] ?? ''));
        $exigirGravarEmpresa($body['empresa'] ?? null);
        $resp = $academiaController->salvar($body);
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_TRILHA_SALVA', $usuarioAdmin['email'], ['id' => $resp['trilha']['id']]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/academia/capa') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $idTrilha = (string)($_POST['id'] ?? '');
        $exigirTrilha($idTrilha);
        $resp = $academiaController->salvarCapa($idTrilha, $_FILES['capa'] ?? []);
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
        } else {
            registrarAuditoriaLgpd('RH_TRILHA_CAPA', $usuarioAdmin['email'], ['id' => $idTrilha]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/academia/capa/remover') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $exigirTrilha((string)($body['id'] ?? ''));
        $academiaController->removerCapa((string)($body['id'] ?? ''));
        echo json_encode(['sucesso' => true]);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/academia/remover') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'remover');
        $exigirTrilha((string)($body['id'] ?? ''));
        $resp = $academiaController->remover((string)($body['id'] ?? ''));
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_TRILHA_REMOVIDA', $usuarioAdmin['email'], ['id' => (string)($body['id'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Desligamentos: data de demissão que dispara o aviso no portal do colaborador (links do Bookings + guia)
    // Links e guia só das empresas que o usuário acessa
    $configsDoUsuario = fn() => $empresasLogado === null
        ? DesligamentoService::configuracaoPorEmpresa()
        : array_intersect_key(DesligamentoService::configuracaoPorEmpresa(), array_flip($empresasLogado));
    if ($method === 'GET' && $route === '/rh/desligamentos') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        echo json_encode(['sucesso' => true, 'desligamentos' => $desligamentoService->listar(), 'colaboradores' => $homologacaoService->colaboradoresParaSeletor(), 'configuracoes' => $configsDoUsuario(), 'limite_guia' => DesligamentoService::limiteUpload()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Links do Bookings e Guia de Desligamento de cada empresa
    if ($method === 'GET' && $route === '/rh/desligamentos/guia') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        $empresa = EmpresaService::normalizar((string)($_GET['empresa'] ?? ''));
        if ($empresa) $exigirEmpresa($podeGravarEmpresa($empresa));
        $guia = $empresa ? DesligamentoService::caminhoDoGuiaDaEmpresa($empresa) : null;
        if (!$guia) {
            http_response_code(404);
            echo json_encode(['erro' => 'Guia não encontrado.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($guia));
        header('Content-Disposition: inline; filename="Guia de Desligamento - ' . $empresa . '.pdf"');
        readfile($guia);
        exit;
    }
    $rotasConfigDesligamento = [
        '/rh/desligamentos/links' => fn() => DesligamentoService::salvarLinks((string)($body['empresa'] ?? ''), (string)($body['homologacao'] ?? ''), (string)($body['documentos'] ?? '')),
        '/rh/desligamentos/guia' => fn() => DesligamentoService::salvarGuia((string)($_POST['empresa'] ?? ''), $_FILES['guia'] ?? []),
        '/rh/desligamentos/guia/remover' => fn() => DesligamentoService::removerGuia((string)($body['empresa'] ?? '')),
    ];
    if ($method === 'POST' && isset($rotasConfigDesligamento[$route])) {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $exigirEmpresa($podeGravarEmpresa((string)($body['empresa'] ?? $_POST['empresa'] ?? '')));
        $resp = $rotasConfigDesligamento[$route]();
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            $empresaAud = (string)($body['empresa'] ?? $_POST['empresa'] ?? '');
            registrarAuditoriaLgpd('RH_DESLIGAMENTO_CONFIG', $usuarioAdmin['email'], ['rota' => $route, 'empresa' => $empresaAud]);
            $resp['configuracoes'] = $configsDoUsuario();
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Colaboradores: cadastro pelo RH (só das empresas que o usuário acessa)
    if ($method === 'GET' && $route === '/rh/colaboradores') {
        exigirPermissao($permissoesLogado, 'rh_colaboradores', 'visualizar');
        $empresasParaEscolher = $empresasLogado ?? EmpresaService::listar();
        echo json_encode(['sucesso' => true, 'colaboradores' => $colaboradorService->listarRh(), 'empresas' => array_values($empresasParaEscolher)], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($method === 'POST' && ($route === '/rh/colaboradores' || $route === '/rh/colaboradores/status')) {
        $novoColab = $route === '/rh/colaboradores' && !empty($body['novo']);
        exigirPermissao($permissoesLogado, 'rh_colaboradores', $route === '/rh/colaboradores/status' ? 'inativar' : ($novoColab ? 'cadastrar' : 'editar'));
        $resp = $route === '/rh/colaboradores'
            ? $colaboradorService->salvarRh($body, $novoColab, $usuarioAdmin['email'], $empresasLogado)
            : $colaboradorService->definirAtivoRh((string)($body['matricula'] ?? ''), !empty($body['ativo']), $usuarioAdmin['email']);
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            $acaoAud = $route === '/rh/colaboradores' ? ($novoColab ? 'RH_COLABORADOR_CADASTRADO' : 'RH_COLABORADOR_ALTERADO') : (!empty($body['ativo']) ? 'RH_COLABORADOR_REATIVADO' : 'RH_COLABORADOR_INATIVADO');
            registrarAuditoriaLgpd($acaoAud, (string)($body['matricula'] ?? ''), ['por' => $usuarioAdmin['email']]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Fichas de EPI: cadastro pelo RH (o colaborador assina no portal)
    if ($method === 'GET' && $route === '/rh/epis') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        // Só as fichas dos colaboradores que o usuário acessa (empresa_grupo vazio = colaborador fora do alcance)
        $fichasEpi = $epiService->listarRh($colaboradorService->getAll());
        if ($empresasLogado !== null) $fichasEpi = array_values(array_filter($fichasEpi, fn($f) => $f['empresa_grupo'] !== ''));
        echo json_encode(['sucesso' => true, 'fichas' => $fichasEpi, 'colaboradores' => $homologacaoService->colaboradoresParaSeletor()], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $rotasEpi = [
        '/rh/epis' => ['editar', fn() => $epiService->salvarRh($body, $colaboradorService->getAll(), $usuarioAdmin['email'])],
        '/rh/epis/importar' => ['publicar', fn() => $epiService->importarRh((array)($body['fichas'] ?? []), $colaboradorService->getAll(), $usuarioAdmin['email'])],
        '/rh/epis/remover' => ['remover', fn() => $epiService->removerRh((string)($body['id'] ?? ''))],
    ];
    if ($method === 'POST' && isset($rotasEpi[$route])) {
        [$acaoEpi, $executar] = $rotasEpi[$route];
        // Ficha nova pede "publicar"; alterar uma existente pede "editar"
        if ($route === '/rh/epis' && empty($body['id'])) $acaoEpi = 'publicar';
        exigirPermissao($permissoesLogado, 'rh_cadernos', $acaoEpi);
        // Alterar ou remover: a ficha existente precisa ser de um colaborador que o usuário acessa
        if (!empty($body['id']) && $route !== '/rh/epis/importar') {
            $fichaAtual = $epiService->findById((string)$body['id']);
            if ($fichaAtual) $exigirColaborador((string)($fichaAtual['matricula'] ?? ''));
        }
        $resp = $executar();
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            $nomeAcao = ['/rh/epis' => 'SALVAR', '/rh/epis/importar' => 'IMPORTAR', '/rh/epis/remover' => 'REMOVER'][$route];
            registrarAuditoriaLgpd('RH_EPI_' . $nomeAcao, $usuarioAdmin['email'], ['id' => (string)($resp['id'] ?? $body['id'] ?? ''), 'matricula' => (string)($body['matricula'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && ($route === '/rh/desligamentos' || $route === '/rh/desligamentos/acao')) {
        exigirPermissao($permissoesLogado, 'rh_cadernos', $route === '/rh/desligamentos' ? 'publicar' : 'editar');
        $exigirColaborador((string)($body['matricula'] ?? ''));
        $resp = $route === '/rh/desligamentos'
            ? $desligamentoService->registrar($body, $usuarioAdmin['email'])
            : $desligamentoService->acaoRh((string)($body['matricula'] ?? ''), (string)($body['acao'] ?? ''));
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd($route === '/rh/desligamentos' ? 'RH_DESLIGAMENTO_REGISTRADO' : 'RH_DESLIGAMENTO_' . strtoupper((string)($body['acao'] ?? '')), $usuarioAdmin['email'], ['matricula' => (string)($body['matricula'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Homologação sindical: agendador com aviso por WhatsApp e e-mail (usa as permissões de rh_cadernos)
    $exigirHomologacao = function (string $id) use ($homologacaoService, $acharPorCampo, $exigirColaborador): void {
        $h = $acharPorCampo($homologacaoService->listar(), 'id', $id);
        if ($h) $exigirColaborador((string)($h['matricula'] ?? ''));
    };
    if ($method === 'GET' && $route === '/rh/homologacoes') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        echo json_encode([
            'sucesso' => true,
            'homologacoes' => $empresasLogado === null ? $homologacaoService->listar() : array_values(array_filter($homologacaoService->listar(), fn($h) => $colaboradorService->visivel((string)($h['matricula'] ?? '')))),
            'colaboradores' => $homologacaoService->colaboradoresParaSeletor(),
            'sindicatos' => $homologacaoService->sindicatosUsados(),
            'documentos_padrao' => HomologacaoService::DOCUMENTOS_PADRAO,
            'lembrete_dias' => HomologacaoService::LEMBRETE_DIAS,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/homologacoes') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'publicar');
        $exigirColaborador((string)($body['matricula'] ?? ''));
        $resp = $homologacaoService->criar($body, $usuarioAdmin['email']);
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_HOMOLOGACAO_AGENDADA', $usuarioAdmin['email'], ['id' => $resp['homologacao']['id']]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/homologacoes/acao') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $exigirHomologacao((string)($body['id'] ?? ''));
        $acaoHom = (string)($body['acao'] ?? '');
        $resp = $homologacaoService->acao((string)($body['id'] ?? ''), $acaoHom, $body, $usuarioAdmin['email']);
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_HOMOLOGACAO_' . strtoupper($acaoHom), $usuarioAdmin['email'], ['id' => (string)($body['id'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/homologacoes/remover') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'remover');
        $exigirHomologacao((string)($body['id'] ?? ''));
        $resp = $homologacaoService->remover((string)($body['id'] ?? ''));
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_HOMOLOGACAO_REMOVIDA', $usuarioAdmin['email'], ['id' => (string)($body['id'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Comunicados (mural de avisos): quem gerencia os cadernos também publica os comunicados
    $exigirComunicado = function (string $id) use ($comunicadosController, $acharPorCampo, $exigirGravarEmpresa): void {
        if ($id === '') return;
        $c = $acharPorCampo($comunicadosController->listarParaRh(), 'id', $id);
        if ($c) $exigirGravarEmpresa($c['empresa'] ?? 'todas');
    };
    if ($method === 'GET' && $route === '/rh/comunicados') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        echo json_encode(['sucesso' => true, 'comunicados' => $filtrarPorEmpresa($comunicadosController->listarParaRh()), 'categorias' => ComunicadosController::CATEGORIAS], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/comunicados') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', empty($body['id']) ? 'publicar' : 'editar');
        $exigirComunicado((string)($body['id'] ?? ''));
        $exigirGravarEmpresa($body['empresa'] ?? null);
        $resp = $comunicadosController->salvar($body, $usuarioAdmin['email']);
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_COMUNICADO_SALVO', $usuarioAdmin['email'], ['id' => $resp['comunicado']['id']]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/comunicados/acao') {
        $acaoCom = (string)($body['acao'] ?? '');
        exigirPermissao($permissoesLogado, 'rh_cadernos', $acaoCom === 'duplicar' ? 'publicar' : 'editar');
        $exigirComunicado((string)($body['id'] ?? ''));
        $resp = $comunicadosController->acao((string)($body['id'] ?? ''), $acaoCom, $usuarioAdmin['email']);
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_COMUNICADO_' . strtoupper($acaoCom), $usuarioAdmin['email'], ['id' => (string)($body['id'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/comunicados/remover') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'remover');
        $exigirComunicado((string)($body['id'] ?? ''));
        $resp = $comunicadosController->remover((string)($body['id'] ?? ''));
        if (!empty($resp['erro'])) {
            http_response_code($resp['status'] ?? 400);
            $resp = ['erro' => $resp['erro']];
        } else {
            registrarAuditoriaLgpd('RH_COMUNICADO_REMOVIDO', $usuarioAdmin['email'], ['id' => (string)($body['id'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Caderno existente: só mexe quem acessa a empresa dele
    $exigirCaderno = function (string $arquivo) use ($cadernosController, $acharPorCampo, $exigirGravarEmpresa, $empresasLogado): void {
        if ($empresasLogado === null || $arquivo === '') return;
        $cad = $acharPorCampo($cadernosController->listar(), 'arquivo', $arquivo);
        if ($cad) $exigirGravarEmpresa($cad['empresa'] ?? 'todas');
    };

    if ($method === 'POST' && $route === '/rh/cadernos') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'publicar');
        $exigirGravarEmpresa((json_decode((string)($_POST['config'] ?? ''), true) ?: [])['empresa'] ?? null);
        // Mesmo nome de arquivo substitui o caderno: só se ele for de uma empresa sua
        $exigirCaderno(basename((string)($_FILES['arquivo']['name'] ?? '')));
        $resp = $cadernosController->salvarUpload($_FILES['arquivo'] ?? []);
        if (empty($resp['erro']) && isset($_POST['config'])) {
            $cadernosController->salvarConfig($resp['arquivo'], json_decode($_POST['config'], true) ?: []);
        }
        if (empty($resp['erro']) && !empty($_FILES['capa']['tmp_name'])) {
            $capa = $cadernosController->salvarCapa($resp['arquivo'], $_FILES['capa']);
            if (!empty($capa['erro'])) $resp['aviso'] = 'Caderno publicado, mas a capa não foi salva: ' . $capa['erro'];
        }
        if (!empty($resp['erro'])) http_response_code(400);
        else registrarAuditoriaLgpd('RH_CADERNO_ENVIADO', $usuarioAdmin['email'], ['arquivo' => $resp['arquivo']]);
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/cadernos/capa') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $arquivoCaderno = (string)($_POST['arquivo'] ?? '');
        $exigirCaderno($arquivoCaderno);
        $resp = $cadernosController->salvarCapa($arquivoCaderno, $_FILES['capa'] ?? []);
        if (!empty($resp['erro'])) http_response_code(400);
        else registrarAuditoriaLgpd('RH_CADERNO_CAPA', $usuarioAdmin['email'], ['arquivo' => $arquivoCaderno]);
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/cadernos/capa/remover') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $exigirCaderno((string)($body['arquivo'] ?? ''));
        $cadernosController->removerCapa((string)($body['arquivo'] ?? ''));
        echo json_encode(['sucesso' => true]);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/cadernos/config') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $exigirCaderno((string)($body['arquivo'] ?? ''));
        if (array_key_exists('empresa', $body) || $empresasLogado !== null) $exigirGravarEmpresa($body['empresa'] ?? null);
        $config = $cadernosController->salvarConfig($body['arquivo'] ?? '', $body);
        if (!$config) {
            http_response_code(404);
            echo json_encode(['erro' => 'Caderno não encontrado.']);
            exit;
        }
        registrarAuditoriaLgpd('RH_CADERNO_CONFIGURADO', $usuarioAdmin['email'], ['arquivo' => $body['arquivo']] + $config);
        echo json_encode(['sucesso' => true, 'config' => $config], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Empresas do grupo: o RH que edita cadernos também gerencia as empresas
    if ($method === 'GET' && $route === '/rh/empresas') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        $empresasDetalhe = EmpresaService::listarDetalhado();
        if ($empresasLogado !== null) $empresasDetalhe = array_values(array_filter($empresasDetalhe, fn($e) => in_array($e['nome'], $empresasLogado, true)));
        echo json_encode(['sucesso' => true, 'empresas' => $empresasDetalhe, 'acessa_todas' => $empresasLogado === null], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $rotasEmpresas = [
        '/rh/empresas' => fn() => EmpresaService::adicionar((string)($body['nome'] ?? '')),
        '/rh/empresas/renomear' => function () use ($body) {
            $atual = EmpresaService::normalizar((string)($body['nome'] ?? ''));
            $resp = EmpresaService::renomear((string)($body['nome'] ?? ''), (string)($body['novo_nome'] ?? ''));
            if (!empty($resp['sucesso']) && $atual) DesligamentoService::aoRenomearEmpresa($atual, trim(preg_replace('/\s+/', ' ', (string)$body['novo_nome'])));
            return $resp;
        },
        '/rh/empresas/remover' => function () use ($body) {
            $atual = EmpresaService::normalizar((string)($body['nome'] ?? ''));
            $resp = EmpresaService::remover((string)($body['nome'] ?? ''));
            if (!empty($resp['sucesso']) && $atual) DesligamentoService::aoRemoverEmpresa($atual);
            return $resp;
        },
        '/rh/empresas/logo' => fn() => EmpresaService::salvarLogo((string)($_POST['nome'] ?? ''), $_FILES['logo'] ?? []),
        '/rh/empresas/logo/remover' => function () use ($body) {
            EmpresaService::removerLogo((string)($body['nome'] ?? ''));
            return ['sucesso' => true];
        },
        '/rh/empresas/colaborador' => fn() => EmpresaService::definirDoColaborador((string)($body['matricula'] ?? ''), (string)($body['empresa'] ?? ''))
    ];
    if ($method === 'POST' && isset($rotasEmpresas[$route])) {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        if ($route === '/rh/empresas') {
            $exigirEmpresa($empresasLogado === null, 'Só quem acessa todas as empresas pode cadastrar uma empresa nova.');
        } elseif ($route === '/rh/empresas/colaborador') {
            $exigirColaborador((string)($body['matricula'] ?? ''));
            $exigirGravarEmpresa($body['empresa'] ?? null);
        } else {
            $exigirGravarEmpresa($route === '/rh/empresas/logo' ? ($_POST['nome'] ?? null) : ($body['nome'] ?? null));
        }
        $resp = $rotasEmpresas[$route]();
        if (!empty($resp['erro'])) http_response_code(400);
        else registrarAuditoriaLgpd('RH_EMPRESAS', $usuarioAdmin['email'], ['rota' => $route] + array_intersect_key($body, array_flip(['nome', 'novo_nome', 'matricula', 'empresa'])));
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/cadernos/categorias') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $resp = $cadernosController->adicionarCategoria((string)($body['nome'] ?? ''));
        if (!empty($resp['erro'])) http_response_code(400);
        else registrarAuditoriaLgpd('RH_CATEGORIA_CRIADA', $usuarioAdmin['email'], ['nome' => $body['nome'] ?? '']);
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/cadernos/categorias/remover') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'editar');
        $resp = $cadernosController->removerCategoria((string)($body['nome'] ?? ''));
        if (!empty($resp['erro'])) http_response_code(400);
        else registrarAuditoriaLgpd('RH_CATEGORIA_REMOVIDA', $usuarioAdmin['email'], ['nome' => $body['nome'] ?? '']);
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // PDF do caderno para o RH conferir
    if ($method === 'GET' && $route === '/rh/cadernos/arquivo') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'visualizar');
        if ($empresasLogado !== null) {
            $cad = $acharPorCampo($cadernosController->listar(), 'arquivo', (string)($_GET['nome'] ?? ''));
            if ($cad) $exigirEmpresa($podeLerEmpresa($cad['empresa'] ?? 'todas'));
        }
        $caminho = $cadernosController->caminhoDoArquivo($_GET['nome'] ?? '');
        if (!$caminho) {
            http_response_code(404);
            echo json_encode(['erro' => 'Caderno não encontrado.']);
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($caminho));
        header('Content-Disposition: inline; filename="' . basename($caminho) . '"');
        readfile($caminho);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/cadernos/remover') {
        exigirPermissao($permissoesLogado, 'rh_cadernos', 'remover');
        $exigirCaderno((string)($body['arquivo'] ?? ''));
        $resultado = $cadernosController->remover($body['arquivo'] ?? '');
        if (!empty($resultado['sucesso'])) {
            registrarAuditoriaLgpd('RH_CADERNO_REMOVIDO', $usuarioAdmin['email'], ['arquivo' => $body['arquivo']]);
        } else {
            http_response_code($resultado['status']);
        }
        echo json_encode(empty($resultado['sucesso']) ? ['erro' => $resultado['erro']] : ['sucesso' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Espelho de qualquer colaborador, por competência
    if ($method === 'GET' && $route === '/rh/ponto') {
        exigirPermissao($permissoesLogado, 'rh_ponto', 'visualizar');
        $matricula = $_GET['matricula'] ?? '';
        $exigirColaborador((string)$matricula);
        echo json_encode([
            'sucesso' => true,
            'competencias' => $pontoController->competencias($matricula),
            'espelho' => $pontoController->getEspelho($matricula, $_GET['competencia'] ?? null)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Holerites de qualquer colaborador, por ano (consulta do RH não registra recebimento)
    if ($method === 'GET' && $route === '/rh/holerites') {
        exigirPermissao($permissoesLogado, 'rh_holerites', 'visualizar');
        $exigirColaborador((string)($_GET['matricula'] ?? ''));
        echo json_encode([
            'sucesso' => true,
            'holerites' => $holeriteService->getHolerites($_GET['matricula'] ?? '', $_GET['ano'] ?? date('Y'))
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Escala de folgas (PRC-153): o RH publica a escala de cada letra e indica os colaboradores
    if ($method === 'GET' && $route === '/rh/escalas-folga') {
        exigirPermissao($permissoesLogado, 'rh_ponto', 'visualizar');
        $colabs = $colaboradorService->getAll();
        echo json_encode([
            'sucesso' => true,
            'escalas' => $empresasLogado === null ? $escalaFolgaService->listarParaRh($colabs) : array_values(array_filter(array_map(function ($e) use ($colaboradorService) {
                // Só os colaboradores das empresas do usuário; escala sem nenhum deles some da lista
                $e['colaboradores'] = array_values(array_filter($e['colaboradores'], fn($c) => $colaboradorService->visivel((string)$c['matricula'])));
                $e['matriculas'] = array_column($e['colaboradores'], 'matricula');
                $e['total'] = count($e['colaboradores']);
                $e['cientes'] = count(array_filter($e['colaboradores'], fn($c) => $c['ciente_em']));
                return $e;
            }, $escalaFolgaService->listarParaRh($colabs)), fn($e) => $e['total'] > 0)),
            'colaboradores' => array_map(fn($c) => [
                'matricula' => $c['matricula'],
                'nome' => $c['nome'],
                'cargo' => $c['cargo'] ?? '',
                'departamento' => $c['departamento'] ?? '',
                'empresa' => EmpresaService::doColaborador($c),
            ], $colabs)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $rotasEscalas = [
        '/rh/escalas-folga' => fn() => $escalaFolgaService->publicar($body, $usuarioAdmin['email']),
        '/rh/escalas-folga/colaboradores' => fn() => $escalaFolgaService->alterarColaboradores((string)($body['id'] ?? ''), (array)($body['matriculas'] ?? [])),
        '/rh/escalas-folga/remover' => fn() => $escalaFolgaService->remover((string)($body['id'] ?? '')),
    ];
    if ($method === 'POST' && isset($rotasEscalas[$route])) {
        exigirPermissao($permissoesLogado, 'rh_ponto', 'importar');
        if ($empresasLogado !== null) {
            foreach ((array)($body['matriculas'] ?? []) as $m) $exigirColaborador((string)$m);
            $escalaAtual = $route === '/rh/escalas-folga' ? null : $acharPorCampo($escalaFolgaService->listarParaRh($colaboradorService->getAll()), 'id', (string)($body['id'] ?? ''));
            $deFora = $escalaAtual ? array_values(array_filter($escalaAtual['matriculas'] ?? [], fn($m) => !$colaboradorService->visivel((string)$m))) : [];
            if ($route === '/rh/escalas-folga/remover') {
                $exigirEmpresa(!$deFora, 'Esta escala tem colaboradores de empresas que você não acessa. Tire só os seus em vez de remover a escala.');
            } elseif ($route === '/rh/escalas-folga/colaboradores' && $deFora) {
                // Quem é de outra empresa continua na escala
                $body['matriculas'] = array_values(array_unique(array_merge($deFora, (array)($body['matriculas'] ?? []))));
            }
        }
        try {
            $resp = $rotasEscalas[$route]();
        } catch (\RuntimeException $e) {
            error_log('[escalas] ' . $e->getMessage() . ' Verifique a permissão de escrita em backend/data.');
            $resp = ['erro' => $e->getMessage()];
        }
        if (!empty($resp['erro'])) {
            http_response_code(400);
        } else {
            registrarAuditoriaLgpd('RH_ESCALA_FOLGA', $usuarioAdmin['email'], ['rota' => $route, 'id' => $resp['escala']['id'] ?? ($body['id'] ?? '')]);
        }
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST' && $route === '/rh/ponto') {
        exigirPermissao($permissoesLogado, 'rh_ponto', 'importar');
        $csv = isset($_FILES['arquivo']['tmp_name']) && is_uploaded_file($_FILES['arquivo']['tmp_name'])
            ? file_get_contents($_FILES['arquivo']['tmp_name'])
            : '';
        if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        $resp = $rhController->importarPlanilha($csv);
        if (!empty($resp['erro']) || empty($resp['importados'])) http_response_code(400);
        if (!empty($resp['importados'])) registrarAuditoriaLgpd('RH_PONTO_IMPORTADO', $usuarioAdmin['email'], ['espelhos' => $resp['importados']]);
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(404);
    echo json_encode(['erro' => 'Endpoint não encontrado.', 'rota' => $route]);
    exit;
}

// 5. Autenticação para rotas protegidas
$authHeader = getBearerToken();
$userSession = validarToken($authHeader);

if (!$userSession || ($userSession['etapa'] ?? '') !== 'autenticado') {
    http_response_code(401);
    echo json_encode(['erro' => 'Acesso não autorizado ou sessão expirada. Faça login.']);
    exit;
}

$colaboradorLogado = $colaboradorService->findById((int)$userSession['colaborador_id']);
// Inativado pelo RH durante a sessão: encerra o acesso
if (!$colaboradorLogado || !ColaboradorService::ativo($colaboradorLogado)) {
    http_response_code(401);
    echo json_encode(['erro' => 'Seu acesso ao portal está desativado. Procure o RH.'], JSON_UNESCAPED_UNICODE);
    exit;
}
$permissoesLogado = $permissaoService->matrizDoColaborador($colaboradorLogado);


// 6. Rota Me (Dados do Usuário Autenticado)
if ($method === 'GET' && $route === '/me') {
    echo json_encode([
        'sucesso' => true,
        'colaborador' => [
            'id' => $colaboradorLogado['id'],
            'nome' => $colaboradorLogado['nome'],
            'matricula' => $colaboradorLogado['matricula'],
            'cpf' => $colaboradorLogado['cpf_formatado'],
            'cargo' => $colaboradorLogado['cargo'],
            'departamento' => $colaboradorLogado['departamento'],
            'empresa' => EmpresaService::doColaborador($colaboradorLogado),
            'empresa_logo' => EmpresaService::versaoDoLogo(EmpresaService::doColaborador($colaboradorLogado)),
            'telefone_atual' => $colaboradorLogado['telefone_atual'],
            'telefone_confirmado_em' => $colaboradorLogado['telefone_confirmado_em'],
            'email' => $colaboradorLogado['email'] ?? null,
            'permissoes' => $permissoesLogado,
            'menus' => $permissaoService->menusDoColaborador($colaboradorLogado)
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 7. Rota de Holerites
if ($method === 'GET' && $route === '/holerites') {
    $ano = $_GET['ano'] ?? '2026';
    $tipo = $_GET['tipo'] ?? null;
    $holerites = $holeriteService->getHolerites($colaboradorLogado['matricula'], $ano, $tipo);

    echo json_encode([
        'sucesso' => true,
        'matricula' => $colaboradorLogado['matricula'],
        'ano' => $ano,
        'tipo_filtro' => $tipo ?: 'todos',
        'total' => count($holerites),
        'holerites' => $holerites
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 7.1. Rota de Pacote de Comprovação de Renda (3 Últimos Holerites em 1 PDF para Financiamento / Caixa)
if ($method === 'GET' && $route === '/holerites/pacote-renda') {
    $meses = isset($_GET['meses']) ? (int)$_GET['meses'] : 3;
    $meses = max(1, min(6, $meses));

    try {
        $pacote = $holeriteService->getPacoteComprovacaoRenda(
            $colaboradorLogado['matricula'],
            $meses,
            $colaboradorLogado
        );

        echo json_encode([
            'sucesso' => true,
            'pacote' => $pacote
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        http_response_code(400);
        echo json_encode(['erro' => $e->getMessage()]);
        exit;
    }
}

// 7.2. Rota de Listagem dos Informes de Rendimentos (IRPF / eSocial)
if ($method === 'GET' && $route === '/informes-rendimentos') {
    $informes = $holeriteService->getInformesRendimentos(
        $colaboradorLogado['matricula'],
        $colaboradorLogado
    );

    echo json_encode([
        'sucesso' => true,
        'informes' => $informes
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 7.3. Rota de Detalhe do Informe de Rendimentos por Ano-Calendário
if ($method === 'GET' && preg_match('#^/informes-rendimentos/([0-9]{4})$#', $route, $matches)) {
    $anoCalendario = $matches[1];
    $informe = $holeriteService->getInformeRendimentosDetalhado(
        $colaboradorLogado['matricula'],
        $anoCalendario,
        $colaboradorLogado
    );

    echo json_encode([
        'sucesso' => true,
        'informe' => $informe
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 7.4. Rota de Histórico de Notificações WhatsApp de Holerites
if ($method === 'GET' && $route === '/whatsapp/notificacoes') {
    $notificacoes = $whatsAppService->getNotificacoesPorColaborador(
        (int)$colaboradorLogado['id'],
        $colaboradorLogado['nome'],
        $colaboradorLogado['telefone_atual'] ?? ''
    );

    echo json_encode([
        'sucesso' => true,
        'telefone_confirmado' => $colaboradorLogado['telefone_atual'] ?? '',
        'total' => count($notificacoes),
        'notificacoes' => $notificacoes
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 7.5. Rota para Reenviar/Disparar Notificação de Holerite via WhatsApp
if ($method === 'POST' && $route === '/whatsapp/reenviar-holerite') {
    $competencia = $body['competencia'] ?? 'Atual';
    $tipoFolha = $body['tipo_folha'] ?? 'Folha Mensal';

    $notificacao = $whatsAppService->notificarHoleriteDisponivel(
        (int)$colaboradorLogado['id'],
        $colaboradorLogado['nome'],
        $colaboradorLogado['telefone_atual'] ?? '',
        $competencia,
        $tipoFolha
    );

    echo json_encode([
        'sucesso' => true,
        'mensagem' => 'Aviso de holerite enviado para seu WhatsApp com sucesso!',
        'notificacao' => $notificacao
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 8. Rota de Detalhe do Holerite
if ($method === 'GET' && preg_match('#^/holerites/([^/]+)$#', $route, $matches)) {
    $holeriteId = $matches[1];
    $detalhe = $holeriteService->getHoleriteDetalhado($colaboradorLogado['matricula'], $holeriteId);

    if (!$detalhe) {
        http_response_code(404);
        echo json_encode(['erro' => 'Holerite não localizado.']);
        exit;
    }

    echo json_encode([
        'sucesso' => true,
        'holerite' => $detalhe,
        'colaborador' => [
            'nome' => $colaboradorLogado['nome'],
            'matricula' => $colaboradorLogado['matricula'],
            'cargo' => $colaboradorLogado['cargo'],
            'departamento' => $colaboradorLogado['departamento'],
            'cpf' => $colaboradorLogado['cpf_formatado']
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 8.1. Rota de Confirmação de Ciência / Aceite do Holerite (Art. 464 CLT para DP)
if ($method === 'POST' && $route === '/holerites/aceitar') {
    $holeriteId = $body['holerite_id'] ?? '';

    if (empty($holeriteId)) {
        http_response_code(400);
        echo json_encode(['erro' => 'Identificador do holerite é obrigatório.']);
        exit;
    }

    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Desconhecido';

    try {
        $holeriteAtualizado = $holeriteService->registrarCiencia(
            $colaboradorLogado['matricula'],
            $holeriteId,
            $ip,
            $userAgent
        );

        echo json_encode([
            'sucesso' => true,
            'mensagem' => 'Comprovante de ciência registrado com sucesso!',
            'holerite' => $holeriteAtualizado,
            'aceite' => $holeriteAtualizado['aceite']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        http_response_code(400);
        echo json_encode(['erro' => $e->getMessage()]);
        exit;
    }
}

// 9. Rota de EPIs do Colaborador (NR-06)
if ($method === 'GET' && $route === '/epis') {
    $dadosEpis = $epiService->getEpisPorColaborador($colaboradorLogado['id']);

    echo json_encode([
        'sucesso' => true,
        'colaborador' => [
            'id' => $colaboradorLogado['id'],
            'nome' => $colaboradorLogado['nome'],
            'matricula' => $colaboradorLogado['matricula']
        ],
        'total_pendentes' => $dadosEpis['total_pendentes'],
        'total_assinados' => $dadosEpis['total_assinados'],
        'pendentes' => $dadosEpis['pendentes'],
        'assinados' => $dadosEpis['assinados']
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 10. Rota para Assinar Eletronicamente o Recibo de EPI
if ($method === 'POST' && $route === '/epis/assinar') {
    $entregaId = $body['entrega_id'] ?? '';
    $assinaturaBase64 = $body['assinatura_base64'] ?? '';

    if (empty($entregaId) || empty($assinaturaBase64)) {
        http_response_code(400);
        echo json_encode(['erro' => 'Identificador da entrega e imagem da assinatura são obrigatórios.']);
        exit;
    }

    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Desconhecido';

    $entregaAssinada = $epiService->assinarEntrega(
        $colaboradorLogado['id'],
        $entregaId,
        $assinaturaBase64,
        $ip,
        $userAgent
    );

    if (!$entregaAssinada) {
        http_response_code(400);
        echo json_encode(['erro' => 'Não foi possível registrar a assinatura do EPI. Verifique a entrega.']);
        exit;
    }

    echo json_encode([
        'sucesso' => true,
        'mensagem' => 'Ficha de EPI assinada com sucesso! Recibo com validade jurídica emitido.',
        'entrega' => $entregaAssinada
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 11. Rota de Detalhe / Recibo de EPI
if ($method === 'GET' && preg_match('#^/epis/recibo/([^/]+)$#', $route, $matches)) {
    $entregaId = $matches[1];
    $entrega = $epiService->findById($entregaId);

    if (!$entrega || (int)$entrega['colaborador_id'] !== (int)$colaboradorLogado['id']) {
        http_response_code(404);
        echo json_encode(['erro' => 'Recibo de EPI não localizado ou sem autorização.']);
        exit;
    }

    echo json_encode([
        'sucesso' => true,
        'entrega' => $entrega
    ], JSON_UNESCAPED_UNICODE);
    exit;
}


// 14. Rota de Férias
if ($method === 'GET' && $route === '/ferias') {
    $ferias = $feriasController->getDadosFerias($colaboradorLogado['matricula']);
    echo json_encode([
        'sucesso' => true,
        'ferias' => $ferias
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 15. Rota de Solicitação de Férias (Desabilitada - Módulo Exclusivo para Consulta)
if ($method === 'POST' && $route === '/ferias/solicitar') {
    http_response_code(403);
    echo json_encode([
        'sucesso' => false,
        'erro' => 'A solicitação de férias pelo portal está desabilitada. O alinhamento de férias é realizado exclusivamente junto à Engenharia de Campo e ao RH da obra.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 16. Rota de Chamados de RH (Autoatendimento)
if ($method === 'GET' && $route === '/chamados') {
    $chamados = $chamadosController->getChamados($colaboradorLogado['id']);
    echo json_encode([
        'sucesso' => true,
        'chamados' => $chamados
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && $route === '/chamados') {
    $resp = $chamadosController->abrirChamado($colaboradorLogado['id'], $colaboradorLogado['matricula'], $body);
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}

// 16.10. Academia Vila Boa (trilhas com cadernos e vídeos, certificado ao concluir)
if ($method === 'GET' && $route === '/academia') {
    echo json_encode(['sucesso' => true, 'trilhas' => $academiaController->listarParaColaborador($colaboradorLogado)], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'GET' && $route === '/academia/certificados') {
    echo json_encode(['sucesso' => true, 'certificados' => $academiaController->certificadosDoColaborador($colaboradorLogado['matricula'])], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && ($route === '/academia/video-concluido' || $route === '/academia/certificado')) {
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $resp = $route === '/academia/certificado'
        ? $academiaController->emitirCertificado($colaboradorLogado, (string)($body['trilha'] ?? ''), $ip, $_SERVER['HTTP_USER_AGENT'] ?? 'Desconhecido')
        : $academiaController->concluirVideo($colaboradorLogado, (string)($body['trilha'] ?? ''), (string)($body['item'] ?? ''), $ip);
    if (!empty($resp['erro'])) {
        http_response_code($resp['status'] ?? 400);
        $resp = ['erro' => $resp['erro']];
    }
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}

// 16.8. Desligamento: aviso com os links de agendamento (homologação e documentos) e o guia da empresa
if ($method === 'GET' && $route === '/desligamento') {
    echo json_encode([
        'sucesso' => true,
        'desligamento' => $desligamentoService->paraColaborador($colaboradorLogado),
        // Para o formulário de homologação no sindicato (menu "Homologação" do portal)
        'sindicatos' => $homologacaoService->sindicatosUsados(),
        'documentos_padrao' => HomologacaoService::DOCUMENTOS_PADRAO,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && $route === '/desligamento/homologacao/cancelar') {
    $resp = $homologacaoService->cancelarPeloColaborador($colaboradorLogado, (string)($body['motivo'] ?? ''));
    if (!empty($resp['erro'])) {
        http_response_code($resp['status'] ?? 400);
        $resp = ['erro' => $resp['erro']];
    } else {
        registrarAuditoriaLgpd('COLABORADOR_HOMOLOGACAO_CANCELADA', $colaboradorLogado['matricula']);
        $resp = ['sucesso' => true, 'desligamento' => $desligamentoService->paraColaborador($colaboradorLogado)];
    }
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && $route === '/desligamento/agendado') {
    $resp = $desligamentoService->marcarAgendado($colaboradorLogado, (string)($body['tipo'] ?? ''), ($body['agendado'] ?? true) !== false);
    if (!empty($resp['erro'])) {
        http_response_code($resp['status'] ?? 400);
        $resp = ['erro' => $resp['erro']];
    } else {
        registrarAuditoriaLgpd('DESLIGAMENTO_AGENDAMENTO_' . strtoupper((string)($body['tipo'] ?? '')), $colaboradorLogado['matricula']);
    }
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}

// Homologação no sindicato: o colaborador informa o dia e o horário que combinou (o RH vê no painel)
if ($method === 'POST' && $route === '/desligamento/homologacao') {
    $resp = $homologacaoService->agendarPeloColaborador($colaboradorLogado, is_array($body) ? $body : []);
    if (!empty($resp['erro'])) {
        http_response_code($resp['status'] ?? 400);
        $resp = ['erro' => $resp['erro']];
    } else {
        registrarAuditoriaLgpd('COLABORADOR_HOMOLOGACAO_AGENDADA', $colaboradorLogado['matricula'], ['id' => $resp['homologacao']['id']]);
        $resp = ['sucesso' => true, 'desligamento' => $desligamentoService->paraColaborador($colaboradorLogado)];
    }
    echo json_encode($resp, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'GET' && $route === '/desligamento/guia') {
    $guia = $desligamentoService->caminhoDoGuia($colaboradorLogado);
    if (!$guia) {
        http_response_code(404);
        echo json_encode(['erro' => 'Guia não encontrado.']);
        exit;
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($guia));
    header('Content-Disposition: inline; filename="Guia de Desligamento - ' . EmpresaService::doColaborador($colaboradorLogado) . '.pdf"');
    readfile($guia);
    exit;
}

// 16.9. Comunicados (mural de avisos) do colaborador
if ($method === 'GET' && $route === '/comunicados') {
    echo json_encode(['sucesso' => true, 'comunicados' => $comunicadosController->listarParaColaborador($colaboradorLogado)], JSON_UNESCAPED_UNICODE);
    exit;
}

// 17. Cadernos do colaborador (todos os PDFs de data/cadernos)
if ($method === 'GET' && $route === '/cadernos') {
    echo json_encode([
        'sucesso' => true,
        'cadernos' => $cadernosController->listarComLeitura($colaboradorLogado)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'GET' && preg_match('#^/cadernos/arquivo$#', $route)) {
    $caminho = $cadernosController->caminhoDoArquivo($_GET['nome'] ?? '');
    $cadernoPedido = $caminho ? $cadernosController->config(basename($caminho)) : null;
    // O RH pode abrir qualquer caderno; o colaborador só os do seu público
    if (!$caminho || (!PermissaoService::pode($permissoesLogado, 'rh_cadernos', 'visualizar') && !$cadernosController->visivelPara($colaboradorLogado, $cadernoPedido))) {
        http_response_code(404);
        echo json_encode(['erro' => 'Caderno não encontrado.']);
        exit;
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($caminho));
    header('Content-Disposition: inline; filename="' . basename($caminho) . '"');
    readfile($caminho);
    exit;
}

// 18. Espelho de ponto com assinatura eletrônica
if ($method === 'GET' && $route === '/ponto') {
    echo json_encode([
        'sucesso' => true,
        'competencias' => $pontoController->competencias($colaboradorLogado['matricula']),
        'espelho' => $pontoController->getEspelho($colaboradorLogado['matricula'], $_GET['competencia'] ?? null)
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && $route === '/ponto/assinar') {
    $competencia = $body['competencia'] ?? '';
    $assinaturaBase64 = $body['assinatura_base64'] ?? '';
    if ($competencia === '' || $assinaturaBase64 === '') {
        http_response_code(400);
        echo json_encode(['erro' => 'Competência e assinatura são obrigatórias.']);
        exit;
    }

    $espelho = $pontoController->assinar(
        $colaboradorLogado,
        $competencia,
        $assinaturaBase64,
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        $_SERVER['HTTP_USER_AGENT'] ?? 'Desconhecido'
    );
    if (!$espelho) {
        http_response_code(400);
        echo json_encode(['erro' => 'Não foi possível assinar este espelho de ponto.']);
        exit;
    }

    echo json_encode(['sucesso' => true, 'espelho' => $espelho], JSON_UNESCAPED_UNICODE);
    exit;
}

// 18.1. Escala de folgas com ciência digital (PRC-153)
if ($method === 'GET' && $route === '/escalas-folga') {
    echo json_encode(['sucesso' => true, 'escalas' => $escalaFolgaService->doColaborador($colaboradorLogado['matricula'])], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && $route === '/escalas-folga/ciencia') {
    try {
        $escala = $escalaFolgaService->registrarCiencia(
            $colaboradorLogado,
            (string)($body['escala_id'] ?? ''),
            $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            $_SERVER['HTTP_USER_AGENT'] ?? 'Desconhecido'
        );
    } catch (\RuntimeException $e) {
        error_log('[escalas] ' . $e->getMessage() . ' Verifique a permissão de escrita em backend/data.');
        http_response_code(500);
        echo json_encode(['erro' => $e->getMessage() . ' Avise o RH.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!$escala) {
        http_response_code(404);
        echo json_encode(['erro' => 'Escala não encontrada.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    registrarAuditoriaLgpd('ESCALA_FOLGA_CIENCIA', $colaboradorLogado['matricula'], ['escala' => $escala['id']]);
    echo json_encode(['sucesso' => true, 'escala' => $escala], JSON_UNESCAPED_UNICODE);
    exit;
}

// 17.1. Confirmação de leitura de caderno ("li e estou ciente")
if ($method === 'POST' && $route === '/cadernos/confirmar-leitura') {
    try {
        $leitura = $cadernosController->confirmarLeitura(
            $colaboradorLogado,
            $body['arquivo'] ?? '',
            $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
            $_SERVER['HTTP_USER_AGENT'] ?? 'Desconhecido'
        );
    } catch (\RuntimeException $e) {
        error_log('[cadernos] ' . $e->getMessage() . ' Verifique a permissão de escrita em backend/data.');
        http_response_code(500);
        echo json_encode(['erro' => $e->getMessage() . ' Avise o RH.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!$leitura) {
        http_response_code(404);
        echo json_encode(['erro' => 'Caderno não encontrado.']);
        exit;
    }
    registrarAuditoriaLgpd('CADERNO_LEITURA_CONFIRMADA', $colaboradorLogado['matricula'], ['arquivo' => $leitura['arquivo']]);
    echo json_encode(['sucesso' => true, 'leitura' => $leitura], JSON_UNESCAPED_UNICODE);
    exit;
}

// Rota não encontrada
http_response_code(404);
echo json_encode(['erro' => 'Endpoint não encontrado.', 'rota' => $route]);
