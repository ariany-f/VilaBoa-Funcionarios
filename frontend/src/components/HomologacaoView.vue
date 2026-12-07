<template>
  <div class="space-y-6 animate-slide-up">
    <div class="sm:bg-white sm:rounded-2xl sm:border border-slate-200 sm:p-7 space-y-5 max-w-3xl">
      <div>
        <h2 class="text-lg font-semibold text-slate-900 tracking-tight">Homologação no sindicato</h2>
        <p class="text-xs text-slate-500 leading-relaxed">Foi desligado e precisa homologar a rescisão no sindicato? Combine o dia e o horário com o sindicato e registre aqui. O RH acompanha a homologação na data e horário marcados.</p>
      </div>

      <div v-if="carregando" class="h-40 rounded-2xl bg-slate-100 animate-pulse" role="status"><span class="sr-only">Carregando...</span></div>

      <template v-else>
        <!-- Pedido do RH aguardando -->
        <div v-if="sindical && sindical.status === 'aguardando' && !editando" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
          O RH pediu que você agende a sua homologação no sindicato<template v-if="sindical.sindicato"> ({{ sindical.sindicato }}<template v-if="sindical.local"> - {{ sindical.local }}</template>)</template>.
        </div>

        <!-- Agendamento existente -->
        <section v-if="agendada && !editando" class="rounded-2xl border p-5 space-y-4" :class="sindical.status === 'realizado' ? 'border-slate-200' : 'border-emerald-200 bg-emerald-50/60'">
          <div class="flex items-start gap-3">
            <span class="w-12 h-12 rounded-xl bg-white border border-emerald-200 flex flex-col items-center justify-center shrink-0 leading-none">
              <span class="text-[10px] font-bold uppercase text-[#9c2337]">{{ MESES[Number(sindical.data_hora.slice(5, 7)) - 1] }}</span>
              <span class="text-lg font-bold text-slate-900">{{ sindical.data_hora.slice(8, 10) }}</span>
            </span>
            <div class="min-w-0 flex-1 space-y-0.5">
              <p class="text-[11px] font-bold uppercase tracking-wider" :class="sindical.status === 'realizado' ? 'text-slate-500' : 'text-emerald-700'">{{ sindical.status === 'realizado' ? 'Homologação realizada' : 'Homologação agendada' }}</p>
              <p class="text-sm font-semibold text-slate-900">{{ diaSemana(sindical.data_hora) }}, {{ dataBr(sindical.data_hora) }} às {{ sindical.data_hora.slice(11, 16) }}</p>
              <p class="text-xs text-slate-600">{{ sindical.sindicato }}<template v-if="sindical.local"> · {{ sindical.local }}</template></p>
              <a v-if="sindical.link" :href="sindical.link" target="_blank" rel="noopener" class="inline-block text-xs font-semibold text-[#9c2337] hover:underline break-all">{{ sindical.link }}</a>
            </div>
          </div>
          <div v-if="sindical.documentos?.length" class="text-xs text-slate-600">
            <p class="font-medium text-slate-700 mb-0.5">Leve os documentos:</p>
            <ul class="list-disc pl-5 space-y-0.5"><li v-for="d in sindical.documentos" :key="d">{{ d }}</li></ul>
          </div>
          <p v-if="sindical.observacoes" class="text-xs text-slate-600"><strong class="text-slate-700">Observações do RH:</strong> {{ sindical.observacoes }}</p>
          <p class="text-[11px] text-slate-500">Você recebe um lembrete antes da data no WhatsApp {{ sindical.telefone || '—' }} e no e-mail {{ sindical.email || '—' }}.</p>
          <div v-if="sindical.status !== 'realizado'" class="flex flex-col sm:flex-row gap-2">
            <button type="button" @click="abrirForm" class="sm:flex-1 h-11 rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-sm font-semibold cursor-pointer">Alterar data ou local</button>
            <button type="button" @click="confirmarCancelar = true" class="sm:flex-1 h-11 rounded-xl border border-slate-300 bg-white hover:bg-rose-50 hover:text-rose-700 text-slate-700 text-sm font-semibold cursor-pointer">Cancelar agendamento</button>
          </div>
          <div v-if="confirmarCancelar" class="rounded-xl border border-rose-200 bg-white p-3 space-y-2">
            <p class="text-xs text-slate-700">Cancelar o agendamento de {{ dataBr(sindical.data_hora) }}? O RH será avisado.</p>
            <div class="flex gap-2">
              <button type="button" @click="cancelar" :disabled="salvando" class="h-10 px-4 rounded-lg bg-rose-700 text-white text-xs font-semibold cursor-pointer disabled:opacity-60">{{ salvando ? 'Cancelando...' : 'Sim, cancelar' }}</button>
              <button type="button" @click="confirmarCancelar = false" class="h-10 px-4 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 cursor-pointer">Não</button>
            </div>
          </div>
        </section>

        <!-- Formulário -->
        <form v-if="!agendada || editando" class="rounded-2xl border border-slate-200 p-5 space-y-3" @submit.prevent="salvar">
          <h3 class="text-sm font-semibold text-slate-900">{{ agendada ? 'Alterar agendamento' : 'Agendar homologação' }}</h3>
          <label class="block text-xs font-medium text-slate-700 space-y-1">
            <span>Sindicato</span>
            <input v-model="form.sindicato" list="vb-sindicatos" type="text" maxlength="120" class="campo" placeholder="Nome do sindicato" @change="completarLocal" />
            <datalist id="vb-sindicatos"><option v-for="s in sindicatos" :key="s.sindicato" :value="s.sindicato" /></datalist>
          </label>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="block text-xs font-medium text-slate-700 space-y-1">
              <span>Data e horário que você agendou</span>
              <input v-model="form.data_hora" type="datetime-local" :min="agoraLocal()" class="campo" />
            </label>
            <label v-if="!sindical" class="block text-xs font-medium text-slate-700 space-y-1">
              <span>Data da demissão <span class="text-slate-400 font-normal">(opcional)</span></span>
              <input v-model="form.data_demissao" type="date" class="campo" />
            </label>
          </div>
          <label class="block text-xs font-medium text-slate-700 space-y-1">
            <span>Endereço <span class="text-slate-400 font-normal">(se for presencial)</span></span>
            <input v-model="form.local" type="text" maxlength="200" class="campo" placeholder="Rua, número, bairro, cidade" />
          </label>
          <label class="block text-xs font-medium text-slate-700 space-y-1">
            <span>Link da reunião <span class="text-slate-400 font-normal">(se for on-line)</span></span>
            <input v-model="form.link" type="text" inputmode="url" maxlength="500" class="campo" placeholder="https://..." />
          </label>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <label class="block text-xs font-medium text-slate-700 space-y-1">
              <span>Seu WhatsApp</span>
              <input v-model="form.telefone" type="tel" maxlength="30" class="campo" placeholder="(00) 00000-0000" />
            </label>
            <label class="block text-xs font-medium text-slate-700 space-y-1">
              <span>Seu e-mail <span class="text-slate-400 font-normal">(pessoal)</span></span>
              <input v-model="form.email" type="email" maxlength="150" class="campo" placeholder="nome@email.com" />
            </label>
          </div>
          <p class="text-[11px] text-slate-400">Você recebe a confirmação e um lembrete antes da data nesses contatos.</p>
          <div v-if="!sindical && docsPadrao.length" class="text-xs text-slate-600">
            <p class="font-medium text-slate-700 mb-0.5">Documentos para levar:</p>
            <ul class="list-disc pl-5 space-y-0.5"><li v-for="d in docsPadrao" :key="d">{{ d }}</li></ul>
          </div>
          <div class="flex flex-col sm:flex-row gap-2 pt-1">
            <button type="submit" :disabled="salvando" class="sm:flex-1 h-11 rounded-xl bg-[#9c2337] hover:bg-[#831b2d] text-white text-sm font-semibold cursor-pointer disabled:opacity-60">{{ salvando ? 'Salvando...' : 'Confirmar agendamento' }}</button>
            <button v-if="agendada" type="button" @click="editando = false" class="sm:flex-1 h-11 rounded-xl border border-slate-300 hover:bg-slate-50 text-slate-700 text-sm font-semibold cursor-pointer">Voltar</button>
          </div>
        </form>

        <p v-if="erro" class="text-xs font-medium text-rose-700" role="alert">{{ erro }}</p>
        <p v-if="ok" class="text-xs font-medium text-emerald-700">{{ ok }}</p>
      </template>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';

const props = defineProps({ colaborador: { type: Object, default: null } });
const emit = defineEmits(['atualizado']);

const MESES = ['JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];
const DIAS = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];
const diaSemana = (iso) => DIAS[new Date(`${iso.slice(0, 10)}T12:00:00`).getDay()];
const dataBr = (iso) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '');
const pad = (n) => String(n).padStart(2, '0');
function agoraLocal() {
  const d = new Date();
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
const token = () => localStorage.getItem('vb_auth_token') || '';

const carregando = ref(true);
const salvando = ref(false);
const erro = ref('');
const ok = ref('');
const editando = ref(false);
const confirmarCancelar = ref(false);
const desligamento = ref(null);
const sindicatos = ref([]);
const docsPadrao = ref([]);
const form = ref({});

const sindical = computed(() => desligamento.value?.homologacao?.sindical || null);
const agendada = computed(() => !!sindical.value && sindical.value.status !== 'aguardando' && !!sindical.value.data_hora);

function preencherForm() {
  const s = sindical.value || {};
  form.value = {
    sindicato: s.sindicato || '',
    data_hora: s.data_hora ? s.data_hora.replace(' ', 'T') : '',
    data_demissao: '',
    local: s.local || '',
    link: s.link || '',
    telefone: s.telefone || props.colaborador?.telefone_atual || '',
    email: s.email || ''
  };
}
function abrirForm() {
  preencherForm();
  erro.value = '';
  ok.value = '';
  confirmarCancelar.value = false;
  editando.value = true;
}
function completarLocal() {
  const s = sindicatos.value.find((x) => x.sindicato.toLowerCase() === form.value.sindicato.trim().toLowerCase());
  if (s && !form.value.local) form.value.local = s.local;
}

async function carregar() {
  try {
    const res = await fetch('/api/desligamento', { headers: { Authorization: `Bearer ${token()}` } });
    const data = await res.json();
    if (!res.ok) throw new Error(data.erro);
    desligamento.value = data.desligamento;
    sindicatos.value = data.sindicatos || [];
    docsPadrao.value = data.documentos_padrao || [];
    preencherForm();
  } catch (e) {
    erro.value = e.message || 'Não foi possível carregar.';
  } finally {
    carregando.value = false;
  }
}

async function enviar(rota, corpo) {
  const res = await fetch(rota, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token()}` },
    body: JSON.stringify(corpo)
  });
  const data = await res.json();
  if (!res.ok) throw new Error(data.erro || 'Não foi possível salvar. Tente novamente.');
  desligamento.value = data.desligamento;
  emit('atualizado', data.desligamento);
}

async function salvar() {
  const f = form.value;
  erro.value = '';
  ok.value = '';
  if (!f.sindicato.trim()) return (erro.value = 'Informe o sindicato.');
  if (!f.data_hora) return (erro.value = 'Informe a data e o horário.');
  if (new Date(f.data_hora).getTime() <= Date.now()) return (erro.value = 'A data e o horário precisam ser futuros.');
  if (!f.telefone.replace(/\D/g, '') && !f.email.trim()) return (erro.value = 'Informe seu WhatsApp ou e-mail para receber a confirmação.');
  salvando.value = true;
  try {
    await enviar('/api/desligamento/homologacao', f);
    editando.value = false;
    ok.value = 'Agendamento registrado. O RH já pode ver no painel e você recebe a confirmação por WhatsApp e e-mail.';
  } catch (e) {
    erro.value = e.message;
  } finally {
    salvando.value = false;
  }
}

async function cancelar() {
  salvando.value = true;
  erro.value = '';
  ok.value = '';
  try {
    await enviar('/api/desligamento/homologacao/cancelar', {});
    confirmarCancelar.value = false;
    preencherForm();
    ok.value = 'Agendamento cancelado. O RH foi avisado.';
  } catch (e) {
    erro.value = e.message;
  } finally {
    salvando.value = false;
  }
}

onMounted(carregar);
</script>

<style scoped>
.campo { width: 100%; height: 2.75rem; padding: 0 0.75rem; border-radius: 0.75rem; border: 1px solid #cbd5e1; background: #fff; font-size: 0.875rem; outline: none; }
.campo:focus { border-color: #9c2337; }
</style>
