<template>
  <div class="min-h-screen bg-[#f7f7f8] text-slate-800">
    <!-- Verificando sessão -->
    <div v-if="verificando" class="min-h-screen flex items-center justify-center">
      <!-- Sem logo até a empresa ser escolhida -->
      <LogoLoader logo="" />
    </div>

    <!-- Login do painel e, para quem tem mais de uma empresa, a escolha da empresa -->
    <!-- Mesmo layout do login do colaborador; o lado institucional em vinho marca a área do RH -->
    <div v-else-if="!usuario || !empresaContexto" class="min-h-[100dvh] flex items-stretch sm:items-center justify-center sm:p-6 lg:p-8 bg-white sm:bg-slate-100">
      <div class="w-full sm:max-w-xl lg:max-w-5xl bg-white sm:rounded-2xl lg:rounded-3xl sm:shadow-2xl overflow-hidden flex flex-col lg:flex-row sm:border border-slate-200">
        <!-- Lado institucional: foto dos hexágonos (public/img/login-rh.webp), sem logo, texto escuro sobre fundo claro -->
        <div
          class="lg:w-1/2 min-h-[260px] lg:min-h-[560px] bg-[#f1efee] bg-cover bg-bottom text-slate-900 p-6 pt-[calc(1.5rem+env(safe-area-inset-top,0px))] sm:p-8 lg:p-12 flex flex-col justify-between"
          :style="{ backgroundImage: `url(${imagemLoginRh})` }"
        >
          <div class="space-y-6">
            <span class="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-wider border border-[#9c2337] text-[#9c2337] px-3 py-1.5 rounded-full whitespace-nowrap">
              <AppIcon name="shield-check" size="12" />
              Área restrita · RH
            </span>
            <div class="space-y-2">
              <h1 class="text-3xl sm:text-4xl lg:text-5xl font-semibold leading-tight tracking-tight">Painel do RH</h1>
              <p class="text-sm sm:text-base text-slate-500">Acesso exclusivo da equipe de Recursos Humanos</p>
            </div>
          </div>
        </div>

        <!-- Escolha da empresa (antes de entrar no painel) -->
        <div v-if="usuario" class="lg:w-1/2 p-6 sm:p-8 lg:p-10 space-y-5 bg-white">
          <div>
            <h2 class="text-xl sm:text-2xl font-semibold text-slate-900 tracking-tight">Escolha a empresa</h2>
            <p class="text-xs sm:text-sm text-slate-500">Olá, {{ usuario.nome.split(' ')[0] }}. Em qual empresa você vai trabalhar agora? Dá para trocar depois no menu lateral.</p>
          </div>
          <div class="space-y-2">
            <button
              v-for="e in empresasContexto"
              :key="e"
              type="button"
              @click="escolherEmpresa(e)"
              class="w-full text-left p-4 rounded-2xl border bg-slate-50/80 hover:border-[#9c2337] hover:bg-rose-50/40 active:scale-[0.99] transition flex items-center gap-3 cursor-pointer"
              :class="e === ultimaEmpresaUsada ? 'border-[#9c2337]/60' : 'border-slate-200/90'"
            >
              <span class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-[#9c2337] shrink-0">
                <AppIcon name="hard-hat" size="18" />
              </span>
              <span class="min-w-0 flex-1">
                <span class="block text-sm font-bold text-slate-800 truncate">{{ e }}</span>
                <span v-if="e === ultimaEmpresaUsada" class="block text-[11px] text-slate-400">Último acesso</span>
              </span>
              <span class="text-slate-400">→</span>
            </button>
          </div>
          <div class="text-center pt-2">
            <button type="button" @click="sair" class="inline-flex items-center gap-1.5 h-9 px-4 rounded-full border border-slate-300 text-[11px] text-slate-700 hover:border-slate-400 hover:text-slate-900 font-semibold transition cursor-pointer">
              <AppIcon name="log-out" size="13" />
              Entrar com outro usuário
            </button>
          </div>
        </div>

        <form v-else class="lg:w-1/2 p-6 sm:p-8 lg:p-10 space-y-5 bg-white" @submit.prevent="entrar">
          <div>
            <h2 class="text-xl sm:text-2xl font-semibold text-slate-900 tracking-tight">Entrar no painel</h2>
            <p class="text-xs sm:text-sm text-slate-500">Use seu e-mail e senha corporativos</p>
          </div>

          <div v-if="erro" class="p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs flex items-start gap-2">
            <AppIcon name="alert-triangle" size="16" class="shrink-0 mt-0.5" />
            <span class="font-medium">{{ erro }}</span>
          </div>

          <label class="block">
            <span class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">E-mail</span>
            <input v-model="email" type="email" inputmode="email" autocomplete="username" autocapitalize="off" required class="w-full px-4 py-3.5 rounded-2xl bg-slate-50 border border-slate-200 text-slate-900 font-semibold text-base focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#9c2337] focus:border-transparent transition" />
          </label>
          <label class="block">
            <span class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1.5">Senha</span>
            <input v-model="senha" type="password" autocomplete="current-password" required class="w-full px-4 py-3.5 rounded-2xl bg-slate-50 border border-slate-200 text-slate-900 font-semibold text-base focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#9c2337] focus:border-transparent transition" />
          </label>

          <button type="submit" :disabled="entrando" class="w-full py-4 px-6 rounded-2xl bg-[#141414] hover:bg-black disabled:opacity-50 active:scale-[0.98] text-white font-bold text-sm tracking-wide shadow-lg shadow-black/20 transition flex items-center justify-center gap-2 cursor-pointer">
            <span v-if="entrando" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
            <span>{{ entrando ? 'Entrando...' : 'Entrar no painel' }}</span>
            <span v-if="!entrando">→</span>
          </button>

          <!-- Acessos de demonstração (somente enquanto ADMIN_DEMO_ATIVO) -->
          <div v-if="demos.length" class="pt-4 border-t border-slate-100 space-y-2">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Acessos de demonstração</p>
            <button
              v-for="d in demos"
              :key="d.email"
              type="button"
              @click="email = d.email; senha = senhaDemo"
              class="w-full text-left p-3 rounded-2xl border border-slate-200/90 hover:border-[#9c2337] bg-slate-50/80 hover:bg-rose-50/40 active:scale-[0.99] transition flex items-center gap-3 cursor-pointer"
            >
              <span class="w-9 h-9 rounded-xl bg-white border border-slate-200 flex items-center justify-center font-semibold text-xs text-[#9c2337] shrink-0">{{ d.nome.slice(0, 2).toUpperCase() }}</span>
              <span class="min-w-0">
                <span class="block text-xs font-bold text-slate-800 truncate">{{ d.nome }}</span>
                <span class="block text-[10px] text-slate-400 truncate">{{ d.email }} · {{ d.perfil }}</span>
              </span>
            </button>
          </div>

          <div class="text-center pt-2">
            <a :href="urlPortal" class="inline-flex items-center gap-1.5 h-9 px-4 rounded-full border border-slate-300 text-[11px] text-slate-700 hover:border-slate-400 hover:text-slate-900 font-semibold transition">
              <AppIcon name="user" size="13" />
              Sou colaborador: ir para o portal
            </a>
          </div>
        </form>
      </div>
    </div>

    <!-- Painel -->
    <div v-else class="flex h-[100dvh] overflow-hidden">
      <aside class="hidden md:flex w-60 shrink-0 flex-col bg-white border-r border-slate-200">
        <div class="h-16 px-4 flex items-center border-b border-slate-200">
          <img v-if="logoEmpresaContexto && !logoFalhou" :src="logoEmpresaContexto" :alt="empresaContexto" @error="logoFalhou = true" class="h-8 w-auto max-w-full object-contain" />
          <span v-else class="text-sm font-bold text-slate-900 truncate">{{ empresaContexto }}</span>
        </div>
        <div v-if="empresasContexto.length > 1" class="px-4 pt-4">
          <label for="empresa-contexto" class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Empresa</label>
          <select id="empresa-contexto" v-model="empresaContexto" class="w-full h-10 px-3 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 outline-none focus:border-[#9c2337] cursor-pointer">
            <option v-for="e in empresasContexto" :key="e" :value="e">{{ e }}</option>
          </select>
        </div>
        <span class="block px-6 pt-5 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Painel do RH</span>
        <nav class="px-3 space-y-1">
          <button
            v-for="s in secoes"
            :key="s.id"
            type="button"
            @click="secao = s.id"
            class="w-full flex items-center gap-3 px-3 py-3 rounded-xl text-xs font-bold transition cursor-pointer"
            :class="secao === s.id ? 'bg-slate-100 text-[#9c2337]' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
          >
            <AppIcon :name="s.icone" size="18" class="text-slate-400" />
            {{ s.rotulo }}
          </button>
        </nav>
        <div class="mt-auto p-3 border-t border-slate-200">
          <div class="flex items-center gap-2.5 p-2 rounded-xl bg-slate-50 border border-slate-200">
            <div class="w-8 h-8 rounded-lg bg-[#141414] text-white flex items-center justify-center text-xs font-semibold shrink-0">{{ usuario.nome.slice(0, 2).toUpperCase() }}</div>
            <div class="min-w-0 flex-1">
              <p class="text-xs font-bold text-slate-900 truncate">{{ usuario.nome }}</p>
              <p class="text-[10px] text-slate-400 truncate">{{ usuario.email }}</p>
            </div>
            <button type="button" @click="sair" class="w-7 h-7 rounded-lg text-slate-400 hover:bg-rose-50 hover:text-rose-700 flex items-center justify-center cursor-pointer" title="Sair" aria-label="Sair">
              <AppIcon name="log-out" size="13" />
            </button>
          </div>
        </div>
      </aside>

      <div class="flex-1 min-w-0 flex flex-col">
        <header class="shrink-0 bg-gradient-to-r from-white to-[#FBF0F2] border-b border-[#f1dde2] px-4 sm:px-6 pt-[env(safe-area-inset-top,0px)] h-[calc(4rem+env(safe-area-inset-top,0px))] flex items-center gap-3">
          <!-- Abre a barra lateral no celular -->
          <button type="button" @click="menuAberto = true" class="md:hidden w-10 h-10 -ml-1 rounded-full text-slate-700 hover:bg-white active:scale-95 flex items-center justify-center cursor-pointer shrink-0" aria-label="Abrir menu">
            <AppIcon name="menu" size="20" />
          </button>
          <!-- Busca de colaborador -->
          <div class="relative flex-1 max-w-md">
            <div class="flex items-center h-9 rounded-lg bg-white border border-[#ead3d9] overflow-hidden">
              <AppIcon name="search" size="15" class="text-slate-400 ml-3 shrink-0" />
              <input
                v-model="busca"
                @focus="buscaAberta = true; carregarColaboradores()"
                @blur="fecharBusca"
                @keydown.enter.prevent="resultados[0] && abrirResumo(resultados[0])"
                type="text"
                placeholder="Buscar colaborador por nome, matrícula ou cargo..."
                class="flex-1 min-w-0 h-full px-3 text-sm text-slate-800 placeholder-slate-400 outline-none"
              />
            </div>
            <div v-if="buscaAberta && busca.trim()" class="absolute left-0 right-0 top-full mt-2 bg-white rounded-xl border border-slate-200 shadow-xl py-2 z-50 max-h-96 overflow-y-auto">
              <p v-if="!resultados.length" class="px-4 py-3 text-sm text-slate-500">Nenhum colaborador encontrado.</p>
              <button
                v-for="c in resultados"
                :key="c.matricula"
                type="button"
                @mousedown.prevent="abrirResumo(c)"
                class="w-full px-4 py-2.5 flex items-center gap-3 text-left hover:bg-slate-50 cursor-pointer"
              >
                <span class="w-8 h-8 rounded-lg bg-slate-100 text-slate-500 flex items-center justify-center shrink-0"><AppIcon name="user" size="15" /></span>
                <span class="min-w-0">
                  <span class="block text-sm font-medium text-slate-800 truncate">{{ c.nome }}</span>
                  <span class="block text-xs text-slate-400 truncate">{{ c.matricula }} · {{ c.cargo }}</span>
                </span>
              </button>
            </div>
          </div>
          <!-- Usuário logado, com a opção de sair -->
          <div class="relative ml-auto shrink-0">
            <button type="button" @click="menuUsuarioAberto = !menuUsuarioAberto" class="flex items-center gap-2.5 h-10 pl-1 pr-1 md:pr-3 rounded-full hover:bg-white/70 cursor-pointer transition" :aria-expanded="menuUsuarioAberto" aria-label="Menu do usuário">
              <span class="w-8 h-8 rounded-full bg-[#9c2337] text-white flex items-center justify-center text-xs font-semibold">{{ iniciais }}</span>
              <span class="hidden md:block text-left leading-tight">
                <span class="block text-xs font-semibold text-slate-900 max-w-[160px] truncate">{{ usuario.nome }}</span>
                <span class="block text-[10px] text-slate-500 max-w-[160px] truncate">{{ usuario.email }}</span>
              </span>
              <AppIcon name="chevron-down" size="14" class="hidden md:block text-slate-400" />
            </button>
            <template v-if="menuUsuarioAberto">
              <div class="fixed inset-0 z-40" @click="menuUsuarioAberto = false"></div>
              <div class="absolute right-0 top-full mt-2 w-64 bg-white rounded-2xl border border-slate-200 shadow-xl z-50 overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100">
                  <p class="text-sm font-semibold text-slate-900 truncate">{{ usuario.nome }}</p>
                  <p class="text-xs text-slate-500 truncate">{{ usuario.email }}</p>
                </div>
                <button type="button" @click="sair" class="w-full px-4 py-3 flex items-center gap-2.5 text-sm font-medium text-rose-700 hover:bg-rose-50 cursor-pointer">
                  <AppIcon name="log-out" size="16" />
                  Sair do painel
                </button>
              </div>
            </template>
          </div>
        </header>

        <main class="flex-1 min-h-0 overflow-y-auto p-4 sm:p-6 lg:p-8 pb-[calc(5.5rem+env(safe-area-inset-bottom,0px))] md:pb-8">
          <RhView :colaborador="usuario" :aba-externa="secao" />
        </main>

        <!-- Seções no celular: barra de abas fixa embaixo, como num app -->
        <nav class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur border-t border-slate-200 pb-[env(safe-area-inset-bottom,0px)]">
          <div class="flex overflow-x-auto overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            <button
              v-for="s in secoes"
              :key="s.id"
              type="button"
              @click="secao = s.id"
              class="h-16 flex-1 min-w-[4.75rem] px-1 flex flex-col items-center justify-center gap-1 cursor-pointer active:scale-95 transition"
              :class="secao === s.id ? 'text-[#9c2337]' : 'text-slate-500'"
            >
              <AppIcon :name="s.icone" size="20" />
              <span class="text-[10px] leading-none whitespace-nowrap" :class="secao === s.id ? 'font-semibold' : ''">{{ s.rotuloCurto || s.rotulo }}</span>
            </button>
          </div>
        </nav>

        <!-- Barra lateral no celular -->
        <div v-if="menuAberto" class="md:hidden fixed inset-0 z-50 flex">
          <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-xs gaveta-fundo" @click="menuAberto = false" aria-hidden="true"></div>
          <aside class="gaveta relative w-[82%] max-w-xs h-full bg-white flex flex-col shadow-2xl" role="dialog" aria-modal="true" aria-label="Menu do painel">
            <div class="px-4 pb-4 pt-[calc(1rem+env(safe-area-inset-top,0px))] border-b border-slate-100 flex items-center justify-between">
              <img v-if="logoEmpresaContexto && !logoFalhou" :src="logoEmpresaContexto" :alt="empresaContexto" @error="logoFalhou = true" class="h-8 w-auto max-w-[70%] object-contain" />
              <span v-else class="text-base font-bold text-slate-900 truncate">{{ empresaContexto }}</span>
              <button type="button" @click="menuAberto = false" class="w-9 h-9 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center active:scale-95 cursor-pointer" aria-label="Fechar menu">
                <AppIcon name="close" size="14" />
              </button>
            </div>
            <div class="p-4">
              <div class="flex items-center gap-3 p-3 rounded-2xl bg-slate-50 border border-slate-200">
                <span class="w-10 h-10 rounded-full bg-[#9c2337] text-white flex items-center justify-center text-sm font-semibold shrink-0">{{ iniciais }}</span>
                <span class="min-w-0">
                  <span class="block text-sm font-semibold text-slate-900 truncate">{{ usuario.nome }}</span>
                  <span class="block text-xs text-slate-500 truncate">{{ usuario.email }}</span>
                </span>
              </div>
            </div>
            <div v-if="empresasContexto.length > 1" class="px-4 pb-3">
              <label for="empresa-contexto-mob" class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Empresa</label>
              <select id="empresa-contexto-mob" v-model="empresaContexto" class="w-full h-12 px-3 rounded-xl border border-slate-200 bg-slate-50 text-sm font-semibold text-slate-700 outline-none focus:border-[#9c2337] cursor-pointer">
                <option v-for="e in empresasContexto" :key="e" :value="e">{{ e }}</option>
              </select>
            </div>
            <span class="px-6 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Painel do RH</span>
            <nav class="flex-1 overflow-y-auto px-3 space-y-1">
              <button
                v-for="s in secoes"
                :key="s.id"
                type="button"
                @click="secao = s.id; menuAberto = false"
                class="w-full flex items-center gap-3 px-3 h-12 rounded-xl text-sm font-semibold transition cursor-pointer"
                :class="secao === s.id ? 'bg-slate-100 text-[#9c2337]' : 'text-slate-700 active:bg-slate-50'"
              >
                <AppIcon :name="s.icone" size="18" :class="secao === s.id ? 'text-[#9c2337]' : 'text-slate-400'" />
                {{ s.rotulo }}
              </button>
            </nav>
            <div class="p-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))] border-t border-slate-100">
              <button type="button" @click="sair" class="w-full h-12 rounded-xl bg-rose-50 text-rose-700 font-semibold text-sm flex items-center justify-center gap-2 active:scale-[0.98] cursor-pointer">
                <AppIcon name="log-out" size="16" />
                Sair do painel
              </button>
            </div>
          </aside>
        </div>
      </div>
    </div>

    <ResumoColaboradorModal
      v-if="colaboradorResumo"
      :colaborador="colaboradorResumo"
      :ano="new Date().getFullYear()"
      :pode-cobrar="pode(usuario, 'rh_acompanhamento', 'cobrar_pendencias')"
      @close="colaboradorResumo = null"
      @abrir-painel="colaboradorResumo = null; secao = 'acompanhamento'"
    />
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import AppIcon from './components/AppIcon.vue';
import LogoLoader from './components/LogoLoader.vue';
import RhView from './components/RhView.vue';
import { empresaContexto, empresasContexto, logoEmpresaContexto, definirEmpresasDoUsuario, empresaSugerida, ultimaEmpresa, limparEmpresaContexto } from './utils/empresaContexto.js';
import ResumoColaboradorModal from './components/ResumoColaboradorModal.vue';
import { pode } from './utils/permissoes.js';
import { tokenAdmin, CHAVE_TOKEN_ADMIN } from './utils/sessaoAdmin.js';

const imagemLoginRh = `${window.location.pathname.replace(/admin\/?$/, '')}img/login-rh.webp`;
const verificando = ref(true);
const usuario = ref(null);
const email = ref('');
const senha = ref('');
const erro = ref('');
const entrando = ref(false);
// Cada seção do painel tem sua rota: /admin#/acompanhamento, #/cadernos, #/ponto, #/holerites
const SECOES_VALIDAS = ['acompanhamento', 'colaboradores', 'comunicados', 'homologacao', 'epi', 'academia', 'cadernos', 'empresas', 'ponto', 'escalas', 'holerites', 'usuarios'];
const secaoDaUrl = () => {
  const h = window.location.hash.replace(/^#\/?/, '').split('?')[0];
  return SECOES_VALIDAS.includes(h) ? h : '';
};
const secao = ref(secaoDaUrl() || 'acompanhamento');

watch(secao, (s) => {
  if (`#/${s}` !== window.location.hash) window.history.pushState({ secao: s }, '', `#/${s}`);
});
window.addEventListener('popstate', () => {
  const s = secaoDaUrl();
  if (s) secao.value = s;
});

// Abre a seção da URL se o perfil tiver acesso a ela; senão, a primeira permitida
function escolherSecaoInicial() {
  const daUrl = secaoDaUrl();
  secao.value = secoes.value.some((s) => s.id === daUrl) ? daUrl : (secoes.value[0]?.id || 'acompanhamento');
}
const demos = ref([]);
const senhaDemo = ref('');

async function carregarDemos() {
  try {
    const data = await (await fetch('/api/admin/usuarios-demo')).json();
    demos.value = data.usuarios_para_teste || [];
    senhaDemo.value = data.senha || '';
  } catch (e) {
    demos.value = [];
  }
}

// Portal do colaborador fica na mesma pasta, sem o "/admin"
const urlPortal = window.location.pathname.replace(/admin\/?$/, '');

const secoes = computed(() => [
  { id: 'acompanhamento', rotulo: 'Acompanhamento', rotuloCurto: 'Início', icone: 'shield-check', tela: 'rh_acompanhamento' },
  { id: 'colaboradores', rotulo: 'Colaboradores', icone: 'user', tela: 'rh_colaboradores' },
  { id: 'comunicados', rotulo: 'Comunicados', icone: 'megaphone', tela: 'rh_cadernos' },
  { id: 'homologacao', rotulo: 'Desligamentos', rotuloCurto: 'Desligamentos', icone: 'calendar', tela: 'rh_cadernos' },
  { id: 'epi', rotulo: 'Fichas de EPI', rotuloCurto: 'EPI', icone: 'hard-hat', tela: 'rh_cadernos' },
  { id: 'academia', rotulo: 'Treinamentos', rotuloCurto: 'Treinamentos', icone: 'graduation-cap', tela: 'rh_cadernos' },
  { id: 'cadernos', rotulo: 'Diretrizes e treinamentos', rotuloCurto: 'Diretrizes', icone: 'landmark', tela: 'rh_cadernos' },
  { id: 'empresas', rotulo: 'Empresas', icone: 'hard-hat', tela: 'rh_cadernos' },
  { id: 'ponto', rotulo: 'Espelho de ponto', rotuloCurto: 'Ponto', icone: 'calendar', tela: 'rh_ponto' },
  { id: 'escalas', rotulo: 'Escala de folgas', rotuloCurto: 'Folgas', icone: 'calendar-check', tela: 'rh_ponto' },
  { id: 'holerites', rotulo: 'Holerites', icone: 'document', tela: 'rh_holerites' },
  { id: 'usuarios', rotulo: 'Usuários', icone: 'users', tela: 'rh_usuarios' }
].filter((s) => pode(usuario.value, s.tela, 'visualizar')));

async function entrar() {
  entrando.value = true;
  erro.value = '';
  try {
    const res = await fetch('/api/admin/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: email.value, senha: senha.value })
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.erro);
    localStorage.setItem(CHAVE_TOKEN_ADMIN, data.admin_token);
    senha.value = '';
    abrirSessao(data.usuario, true);
  } catch (e) {
    erro.value = e.message || 'Não foi possível entrar.';
  } finally {
    entrando.value = false;
  }
}

// Sessão aberta: com uma empresa só, entra direto; com mais de uma, escolhe antes de entrar.
// No login a escolha é sempre pedida; ao reabrir o painel com a sessão ativa, volta na última empresa.
function abrirSessao(u, noLogin) {
  definirEmpresasDoUsuario(u.empresas);
  usuario.value = u;
  ultimaEmpresaUsada.value = ultimaEmpresa();
  const sugerida = empresaSugerida();
  empresaContexto.value = (empresasContexto.value.length === 1 || !noLogin) ? sugerida : '';
  escolherSecaoInicial();
}

const ultimaEmpresaUsada = ref('');
function escolherEmpresa(nome) {
  empresaContexto.value = nome;
}

// Logo da empresa escolhida; sem logo cadastrado (ou com erro ao carregar), mostra o nome
const logoFalhou = ref(false);
watch(logoEmpresaContexto, () => { logoFalhou.value = false; });

// Cadastro de empresas mudou (nome, logo): atualiza as empresas do usuário e o logo do painel
window.addEventListener('vb-empresas-atualizadas', async () => {
  if (!usuario.value) return;
  try {
    const res = await fetch('/api/admin/me', { headers: { 'Authorization': `Bearer ${tokenAdmin()}` } });
    if (!res.ok) return;
    const u = (await res.json()).usuario;
    definirEmpresasDoUsuario(u.empresas);
    if (!empresasContexto.value.includes(empresaContexto.value)) empresaContexto.value = empresasContexto.value[0] || '';
    // Permissões e menus também podem ter mudado (tela de usuários e perfis)
    usuario.value = { ...usuario.value, ...u };
    if (!secoes.value.some((s) => s.id === secao.value)) secao.value = secoes.value[0]?.id || 'acompanhamento';
  } catch (e) { /* mantém o que está na tela */ }
});

const menuAberto = ref(false);
const menuUsuarioAberto = ref(false);
const iniciais = computed(() => (usuario.value?.nome || '').split(' ').filter(Boolean).slice(0, 2).map((p) => p[0]).join('').toUpperCase());

function sair() {
  menuAberto.value = false;
  menuUsuarioAberto.value = false;
  localStorage.removeItem(CHAVE_TOKEN_ADMIN);
  usuario.value = null;
  limparEmpresaContexto();
  colaboradores.value = null;
  carregarDemos();
}

// Busca de colaborador (usa o resumo do RH)
const busca = ref('');
const buscaAberta = ref(false);
const colaboradores = ref(null);
const colaboradorResumo = ref(null);

async function carregarColaboradores() {
  if (colaboradores.value) return;
  try {
    const res = await fetch(`/api/rh/resumo?ano=${new Date().getFullYear()}`, { headers: { 'Authorization': `Bearer ${tokenAdmin()}` } });
    const data = await res.json();
    colaboradores.value = res.ok ? data.colaboradores || [] : [];
  } catch (e) {
    colaboradores.value = [];
  }
}

const resultados = computed(() => {
  const termo = busca.value.trim().toLowerCase();
  if (!termo) return [];
  return (colaboradores.value || [])
    .filter((c) => !empresaContexto.value || c.empresa === empresaContexto.value)
    .filter((c) => [c.nome, c.matricula, c.cargo, c.departamento].some((t) => (t || '').toLowerCase().includes(termo)))
    .slice(0, 8);
});

function abrirResumo(c) {
  colaboradorResumo.value = c;
  busca.value = '';
  buscaAberta.value = false;
}

function fecharBusca() {
  setTimeout(() => { buscaAberta.value = false; }, 120);
}

onMounted(async () => {
  const token = tokenAdmin();
  if (token) {
    try {
      const res = await fetch('/api/admin/me', { headers: { 'Authorization': `Bearer ${token}` } });
      if (res.ok) {
        abrirSessao((await res.json()).usuario, false);
      } else {
        localStorage.removeItem(CHAVE_TOKEN_ADMIN);
      }
    } catch (e) {
      // segue para o login
    }
  }
  verificando.value = false;
  if (!usuario.value) carregarDemos();
});
</script>

<style scoped>
.gaveta {
  animation: gaveta-entra 0.22s ease-out;
}
.gaveta-fundo {
  animation: fundo-entra 0.2s ease-out;
}
@keyframes gaveta-entra {
  from { transform: translateX(-100%); }
  to { transform: translateX(0); }
}
@keyframes fundo-entra {
  from { opacity: 0; }
  to { opacity: 1; }
}
@media (prefers-reduced-motion: reduce) {
  .gaveta, .gaveta-fundo { animation: none; }
}
</style>
