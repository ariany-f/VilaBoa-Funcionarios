<template>
  <Teleport to="body">
    <div v-if="aberto && dados" class="fixed inset-0 z-[75] flex items-end sm:items-center justify-center p-0 sm:p-4 bg-slate-900/60 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="desligamento-titulo">
      <div class="bg-white w-full sm:max-w-lg max-h-[92vh] rounded-t-3xl sm:rounded-2xl shadow-2xl flex flex-col overflow-hidden border border-slate-200 animate-slide-up" @click.stop>
        <div class="px-6 pt-6 pb-4 space-y-1.5">
          <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-[#9c2337] bg-[#fdf2f4] border border-rose-200 px-2.5 py-1 rounded-full">
            <AppIcon name="calendar" size="12" />
            Desligamento
          </span>
          <h3 id="desligamento-titulo" class="text-xl font-semibold text-slate-900 tracking-tight">Agende sua homologação</h3>
          <p class="text-xs text-slate-600 leading-relaxed">
            Seu desligamento da {{ dados.empresa }}<template v-if="dados.data_demissao"> foi registrado em {{ dataBr(dados.data_demissao) }}</template>.
            <template v-if="sindical">Para concluir, agende os itens abaixo. A homologação é no sindicato: combine o dia e o horário com ele e informe aqui.</template>
            <template v-else>Para concluir, agende pelos links abaixo e depois toque em <strong>Já agendei</strong>.</template>
          </p>
        </div>

        <div class="overflow-y-auto px-6 pb-2 space-y-3">
          <section v-for="item in itens" :key="item.tipo" class="rounded-2xl border p-4 space-y-3" :class="item.agendado ? 'border-emerald-200 bg-emerald-50/60' : 'border-slate-200'">
            <div class="flex items-start gap-3">
              <span class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0" :class="item.agendado ? 'bg-emerald-100 text-emerald-700' : 'bg-[#fdf2f4] text-[#9c2337]'">
                <AppIcon :name="item.agendado ? 'check' : item.icone" size="16" />
              </span>
              <div class="min-w-0 flex-1">
                <h4 class="text-sm font-semibold text-slate-900">{{ item.titulo }}</h4>
                <p class="text-xs text-slate-500 leading-relaxed">{{ item.agendado ? item.feito : item.descricao }}</p>
                <a v-if="item.sindical && item.agendado && sindical.link" :href="sindical.link" target="_blank" rel="noopener" class="inline-block mt-1 text-xs font-semibold text-[#9c2337] hover:underline break-all">{{ sindical.link }}</a>
              </div>
            </div>

            <!-- Homologação no sindicato: o colaborador registra o dia e o horário aqui no portal -->
            <template v-if="item.sindical">
              <form v-if="editando" class="space-y-2.5" @submit.prevent="agendarSindicato">
                <label class="block text-xs font-medium text-slate-700 space-y-1">
                  <span>Sindicato</span>
                  <input v-model="form.sindicato" type="text" maxlength="120" required class="campo" placeholder="Nome do sindicato" />
                </label>
                <label class="block text-xs font-medium text-slate-700 space-y-1">
                  <span>Data e horário que você agendou</span>
                  <input v-model="form.data_hora" type="datetime-local" :min="agoraLocal()" required class="campo" />
                </label>
                <label class="block text-xs font-medium text-slate-700 space-y-1">
                  <span>Endereço <span class="text-slate-400 font-normal">(se for presencial)</span></span>
                  <input v-model="form.local" type="text" maxlength="200" class="campo" placeholder="Rua, número, bairro, cidade" />
                </label>
                <label class="block text-xs font-medium text-slate-700 space-y-1">
                  <span>Link da reunião <span class="text-slate-400 font-normal">(se for on-line)</span></span>
                  <input v-model="form.link" type="text" inputmode="url" maxlength="500" class="campo" placeholder="https://..." />
                </label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                  <label class="block text-xs font-medium text-slate-700 space-y-1">
                    <span>Seu WhatsApp</span>
                    <input v-model="form.telefone" type="tel" maxlength="30" class="campo" placeholder="(00) 00000-0000" />
                  </label>
                  <label class="block text-xs font-medium text-slate-700 space-y-1">
                    <span>Seu e-mail</span>
                    <input v-model="form.email" type="email" maxlength="150" class="campo" placeholder="nome@email.com" />
                  </label>
                </div>
                <p class="text-[11px] text-slate-400">Você recebe a confirmação e um lembrete antes da data nesses contatos.</p>
                <div class="flex flex-col sm:flex-row gap-2">
                  <button type="submit" :disabled="salvando === 'sindical'" class="sm:flex-1 h-11 rounded-xl bg-[#9c2337] hover:bg-[#831b2d] text-white text-sm font-semibold cursor-pointer disabled:opacity-60">
                    {{ salvando === 'sindical' ? 'Salvando...' : 'Confirmar agendamento' }}
                  </button>
                  <button v-if="item.agendado" type="button" @click="editando = false" class="sm:flex-1 h-11 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold cursor-pointer">Voltar</button>
                </div>
              </form>
              <button v-else-if="!item.agendado" type="button" @click="abrirForm" class="w-full h-11 rounded-xl bg-[#9c2337] hover:bg-[#831b2d] text-white text-sm font-semibold flex items-center justify-center gap-1.5 cursor-pointer">
                Informar dia e horário
                <AppIcon name="chevron-right" size="14" />
              </button>
              <template v-else>
                <div v-if="sindical.documentos.length" class="text-xs text-slate-600">
                  <p class="font-medium text-slate-700 mb-0.5">Leve os documentos:</p>
                  <ul class="list-disc pl-5 space-y-0.5"><li v-for="doc in sindical.documentos" :key="doc">{{ doc }}</li></ul>
                </div>
                <button v-if="sindical.status !== 'realizado'" type="button" @click="abrirForm" class="text-[11px] text-slate-500 underline cursor-pointer">Mudou a data? Alterar agendamento</button>
              </template>
            </template>

            <template v-else>
              <div v-if="!item.agendado" class="flex flex-col sm:flex-row gap-2">
                <a :href="item.link" target="_blank" rel="noopener" class="sm:flex-1 h-11 rounded-xl bg-[#9c2337] hover:bg-[#831b2d] text-white text-sm font-semibold flex items-center justify-center gap-1.5">
                  Abrir agenda
                  <AppIcon name="chevron-right" size="14" />
                </a>
                <button type="button" @click="marcar(item.tipo, true)" :disabled="salvando === item.tipo" class="sm:flex-1 h-11 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold cursor-pointer disabled:opacity-60">
                  {{ salvando === item.tipo ? 'Salvando...' : 'Já agendei' }}
                </button>
              </div>
              <button v-else-if="item.podeDesfazer" type="button" @click="marcar(item.tipo, false)" class="text-[11px] text-slate-500 underline cursor-pointer">Ainda não agendei</button>
              <button v-if="item.tipo === 'homologacao' && !item.agendado" type="button" @click="$emit('ir-homologacao')" class="block text-[11px] font-semibold text-[#9c2337] underline cursor-pointer">Sua homologação é no sindicato? Agende aqui</button>
            </template>
          </section>

          <button v-if="dados.tem_guia" type="button" @click="abrirGuia" class="w-full flex items-center gap-3 text-left rounded-2xl border border-slate-200 px-4 py-3 hover:bg-slate-50 cursor-pointer">
            <span class="w-9 h-9 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center shrink-0"><AppIcon name="document" size="16" /></span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-slate-900">Guia de Desligamento</span>
              <span class="block text-xs text-slate-500">Documentos, verbas rescisórias, FGTS, seguro-desemprego e prevenção a golpes.</span>
            </span>
            <AppIcon name="download" size="16" class="text-slate-400 shrink-0" />
          </button>
          <p v-if="erro" class="text-xs font-medium text-rose-700">{{ erro }}</p>
        </div>

        <div class="px-6 py-4 border-t border-slate-100">
          <button type="button" @click="$emit('fechar')" class="w-full h-11 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold cursor-pointer">{{ dados.mostrar ? 'Lembrar depois' : 'Fechar' }}</button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({
  aberto: { type: Boolean, default: false },
  dados: { type: Object, default: null }
});
const emit = defineEmits(['fechar', 'atualizado', 'ir-homologacao']);

const salvando = ref('');
const erro = ref('');
const token = () => localStorage.getItem('vb_auth_token') || '';
const dataBr = (iso) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '');
const dataHoraBr = (iso) => (iso ? `${dataBr(iso)} às ${iso.slice(11, 16)}` : '');

const sindical = computed(() => props.dados?.homologacao?.sindical || null);
const DIAS = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
const diaSemana = (iso) => DIAS[new Date(`${iso.slice(0, 10)}T12:00:00`).getDay()];

const itens = computed(() => {
  const d = props.dados;
  const s = sindical.value;
  const homologacao = s
    ? {
        tipo: 'homologacao',
        sindical: true,
        icone: 'calendar',
        titulo: 'Homologação no sindicato',
        descricao: `Combine o dia e o horário com o sindicato${s.sindicato ? ' (' + s.sindicato + (s.local ? ' - ' + s.local : '') + ')' : ''} e informe aqui. O RH acompanha a homologação na data marcada.`,
        feito: s.data_hora
          ? `${s.status === 'realizado' ? 'Realizada' : 'Agendada'} para ${diaSemana(s.data_hora)}, ${dataHoraBr(s.data_hora)} · ${s.sindicato}${s.local ? ' (' + s.local + ')' : ''}.`
          : '',
        agendado: s.status !== 'aguardando'
      }
    : {
        tipo: 'homologacao',
        icone: 'calendar',
        titulo: 'Homologação com o DP',
        descricao: 'Escolha o dia e o horário para a homologação da sua rescisão com o Departamento Pessoal.',
        feito: `Você informou que agendou${d.homologacao.agendado_em ? ' em ' + dataBr(d.homologacao.agendado_em) : ''}.`,
        link: d.links.homologacao,
        agendado: d.homologacao.agendado,
        podeDesfazer: true
      };
  return [
    homologacao,
    {
      tipo: 'documentos',
      icone: 'document',
      titulo: 'Retirada da documentação',
      descricao: 'Agende quando vai buscar os documentos da rescisão.',
      feito: `Você informou que agendou${d.documentos.agendado_em ? ' em ' + dataBr(d.documentos.agendado_em) : ''}.`,
      link: d.links.documentos,
      agendado: d.documentos.agendado,
      podeDesfazer: true
    }
  ];
});

// ---------- Agendamento da homologação no sindicato ----------
const editando = ref(false);
const form = ref({});
const pad = (n) => String(n).padStart(2, '0');
function agoraLocal() {
  const d = new Date();
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
function abrirForm() {
  const s = sindical.value;
  form.value = {
    sindicato: s.sindicato || '',
    data_hora: s.data_hora ? s.data_hora.replace(' ', 'T') : '',
    local: s.local || '',
    link: s.link || '',
    telefone: s.telefone || '',
    email: s.email || ''
  };
  erro.value = '';
  editando.value = true;
}
// Ao abrir o aviso com o pedido ainda aguardando, o formulário já aparece aberto
watch(() => [props.aberto, sindical.value?.status], ([aberto, status]) => {
  if (aberto && status === 'aguardando' && !editando.value) abrirForm();
  if (!aberto) editando.value = false;
}, { immediate: true });

async function agendarSindicato() {
  const f = form.value;
  if (!f.sindicato.trim()) return (erro.value = 'Informe o sindicato.');
  if (!f.data_hora) return (erro.value = 'Informe a data e o horário.');
  if (new Date(f.data_hora).getTime() <= Date.now()) return (erro.value = 'A data e o horário precisam ser futuros.');
  if (!f.telefone.replace(/\D/g, '') && !f.email.trim()) return (erro.value = 'Informe seu WhatsApp ou e-mail para receber a confirmação.');
  salvando.value = 'sindical';
  erro.value = '';
  try {
    const res = await fetch('/api/desligamento/homologacao', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token()}` },
      body: JSON.stringify(f)
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.erro);
    editando.value = false;
    emit('atualizado', data.desligamento);
  } catch (e) {
    erro.value = e.message || 'Não foi possível salvar. Tente novamente.';
  } finally {
    salvando.value = '';
  }
}

async function marcar(tipo, agendado) {
  salvando.value = tipo;
  erro.value = '';
  try {
    const res = await fetch('/api/desligamento/agendado', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token()}` },
      body: JSON.stringify({ tipo, agendado })
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.erro);
    emit('atualizado', data.desligamento);
  } catch (e) {
    erro.value = e.message || 'Não foi possível salvar. Tente novamente.';
  } finally {
    salvando.value = '';
  }
}

// Abre o PDF numa aba nova (aberta já no clique para o navegador não bloquear)
async function abrirGuia() {
  const aba = window.open('', '_blank');
  try {
    const res = await fetch('/api/desligamento/guia', { headers: { Authorization: `Bearer ${token()}` } });
    if (!res.ok) throw new Error();
    const url = URL.createObjectURL(await res.blob());
    if (aba) aba.location.href = url;
    else window.location.href = url;
  } catch (e) {
    aba?.close();
    erro.value = 'Não foi possível abrir o guia.';
  }
}
</script>

<style scoped>
.campo { width: 100%; height: 2.75rem; padding: 0 0.75rem; border-radius: 0.75rem; border: 1px solid #cbd5e1; background: #fff; font-size: 0.875rem; outline: none; }
.campo:focus { border-color: #9c2337; }
</style>
