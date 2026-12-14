<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useUiStore } from '@/stores/ui'
import {
  ScanLine,
  Sun,
  Moon,
  Lock,
  Phone,
  ArrowRight,
  ArrowLeft,
  BarChart3,
  MessageSquare,
  ShieldCheck,
  Building2,
} from 'lucide-vue-next'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const ui = useUiStore()

const phone = ref('')
const password = ref('')
const errorMessage = ref('')

// Multi-school context selection state (shown when same phone is registered in >1 school/role)
const contextSelection = ref(null) // { selectionToken, phone, accounts: [] }

const demoUsers = [
  { label: 'Okul Müdürü', phone: '05000000002', badge: 'Örnek Anadolu', dot: 'bg-[#0067c0]' },
  { label: 'Öğretmen', phone: '05000000003', badge: 'Örnek Anadolu', dot: 'bg-[#0099bc]' },
  { label: 'Öğrenci', phone: '05000000004', badge: '12-A · Deniz', dot: 'bg-[#107c10]' },
  { label: 'Veli', phone: '05000000005', badge: 'Selin Kaya (2 Öğr.)', dot: 'bg-[#ca5010]' },
  { label: 'Süper Admin', phone: '05000000001', badge: 'Tüm Okullar', dot: 'bg-[#744da9]' },
]

function fillDemo(demoPhone) {
  phone.value = demoPhone
  password.value = 'Demo1234!'
  errorMessage.value = ''
  contextSelection.value = null
}

async function handleSubmit() {
  errorMessage.value = ''
  try {
    const res = await auth.login(phone.value, password.value)
    if (res.requiresContextSelection) {
      contextSelection.value = {
        selectionToken: res.selectionToken,
        phone: res.phone,
        accounts: res.accounts,
      }
      return
    }
    ui.notify('Hoş geldiniz! Başarıyla giriş yapıldı.', 'success')
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    router.push(redirect)
  } catch (err) {
    errorMessage.value =
      err.response?.data?.error?.message || 'Giriş sırasında bir hata oluştu. Lütfen tekrar deneyin.'
  }
}

async function handleSelectAccount(account) {
  if (!contextSelection.value) return
  errorMessage.value = ''
  try {
    await auth.selectContext(contextSelection.value.selectionToken, account.user_id)
    ui.notify(`${account.school_name} (${t(`roles.${account.role}`)}) olarak giriş yapıldı.`, 'success')
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/'
    router.push(redirect)
  } catch (err) {
    errorMessage.value = err.response?.data?.error?.message || 'Kurum seçimi tamamlanamadı.'
  }
}
</script>

<template>
  <div class="bg-app-mesh relative flex min-h-screen items-center justify-center p-4 sm:p-6">
    <!-- Windows 11 Desktop Floating Login Application Window -->
    <div class="win-frame animate-win-open w-full max-w-4xl overflow-hidden rounded-[8px]">
      <!-- Windows Title Bar -->
      <div class="flex h-10 select-none items-center justify-between border-b border-black/[0.08] bg-[#f3f3f3] px-3 dark:border-white/[0.08] dark:bg-[#202020]">
        <div class="flex items-center gap-2 text-[12px]">
          <span class="flex h-5 w-5 items-center justify-center rounded-[4px] bg-[#0067c0] text-white dark:bg-[#0078d4]">
            <ScanLine class="h-3.5 w-3.5" />
          </span>
          <span class="font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">{{ t('app.name') }}</span>
          <span class="text-black/30 dark:text-white/30">—</span>
          <span class="text-[#5c5c5c] dark:text-[#a8a8a8]">
            {{ contextSelection ? 'Kurum Seçimi' : 'Oturum Açma Penceresi' }}
          </span>
        </div>

        <div class="flex items-center">
          <button
            type="button"
            class="inline-flex h-8 items-center gap-1.5 rounded-[4px] px-2.5 text-[11px] font-medium text-[#333] transition hover:bg-black/[0.05] dark:text-[#e0e0e0] dark:hover:bg-white/[0.08]"
            @click="ui.toggleDarkMode"
          >
            <Sun v-if="ui.darkMode" class="h-3.5 w-3.5 text-amber-400" />
            <Moon v-else class="h-3.5 w-3.5 text-[#0067c0]" />
            <span class="hidden sm:inline">{{ ui.darkMode ? 'Açık Tema' : 'Koyu Tema' }}</span>
          </button>
        </div>
      </div>

      <!-- Window Interior: Left Mica Info Pane + Right WinUI 3 Form Pane -->
      <div class="grid lg:grid-cols-12">
        <!-- Left Mica Info Panel -->
        <div class="hidden flex-col justify-between bg-[#f3f3f3] p-7 dark:bg-[#202020] lg:col-span-5 lg:flex">
          <div class="space-y-4">
            <div class="inline-flex items-center gap-1.5 rounded-[4px] border border-[#0067c0]/25 bg-[#eff6fc] px-2.5 py-1 text-[11px] font-semibold text-[#0067c0] dark:border-[#60cdff]/30 dark:bg-[#0067c0]/20 dark:text-[#60cdff]">
              <ShieldCheck class="h-3.5 w-3.5" /> Kurumsal Optik Okuma &amp; Psikometri
            </div>

            <h1 class="text-2xl font-bold leading-snug tracking-tight text-[#1a1a1a] dark:text-white">
              Sınav analizlerinizi masaüstü hızında yönetin.
            </h1>

            <p class="text-[13px] leading-relaxed text-[#5c5c5c] dark:text-[#b0b0b0]">
              Telefon numaranızla güvenle giriş yapın. Birden fazla kurumda göreviniz varsa giriş sonrası kurumunuzu seçerek ilgili yetkinizle devam edebilirsiniz.
            </p>
          </div>

          <div class="mt-6 space-y-2.5">
            <div class="card flex items-start gap-3 p-3">
              <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[4px] bg-[#eff6fc] text-[#0067c0] dark:bg-[#0067c0]/20 dark:text-[#60cdff]">
                <ScanLine class="h-4 w-4" />
              </div>
              <div>
                <div class="text-[12.5px] font-semibold text-[#1a1a1a] dark:text-white">%99+ Hassasiyetli OMR Motoru</div>
                <div class="text-[11px] text-[#5c5c5c] dark:text-[#a8a8a8]">Toplu PDF, tarayıcı veya fotoğraf ile anında okuma.</div>
              </div>
            </div>

            <div class="card flex items-start gap-3 p-3">
              <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[4px] bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
                <BarChart3 class="h-4 w-4" />
              </div>
              <div>
                <div class="text-[12.5px] font-semibold text-[#1a1a1a] dark:text-white">Psikometrik Analiz &amp; KR-20</div>
                <div class="text-[11px] text-[#5c5c5c] dark:text-[#a8a8a8]">Soru güçlüğü, ayırt edicilik ve kazanım karneleri.</div>
              </div>
            </div>

            <div class="card flex items-start gap-3 p-3">
              <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-[4px] bg-sky-50 text-sky-700 dark:bg-sky-950/60 dark:text-sky-300">
                <MessageSquare class="h-4 w-4" />
              </div>
              <div>
                <div class="text-[12.5px] font-semibold text-[#1a1a1a] dark:text-white">Okul Bazlı SMS &amp; Veli Portalı</div>
                <div class="text-[11px] text-[#5c5c5c] dark:text-[#a8a8a8]">Tek telefon numarasıyla çoklu öğrenci ve çoklu kurum erişimi.</div>
              </div>
            </div>
          </div>
        </div>

        <!-- Right Windows Form Surface -->
        <div class="border-black/[0.07] bg-white p-6 dark:border-white/[0.07] dark:bg-[#2b2b2b] sm:p-8 lg:col-span-7 lg:border-l">
          <!-- STEP 2: MULTI-SCHOOL / MULTI-ROLE CONTEXT PICKER -->
          <template v-if="contextSelection">
            <div class="mb-5 flex items-start justify-between gap-2">
              <div>
                <h2 class="text-xl font-semibold text-[#1a1a1a] dark:text-white">Kurum Seçin</h2>
                <p class="mt-0.5 text-xs text-[#5c5c5c] dark:text-[#a8a8a8]">
                  <strong>{{ contextSelection.phone }}</strong> telefon numarasıyla birden fazla kurum/yetki kaydınız bulundu. Devam etmek istediğiniz kurumu seçin:
                </p>
              </div>
              <button
                type="button"
                class="btn-secondary shrink-0 px-2.5 py-1.5 text-xs"
                @click="contextSelection = null"
              >
                <ArrowLeft class="h-3.5 w-3.5" /> Geri
              </button>
            </div>

            <div
              v-if="errorMessage"
              class="mb-4 rounded-[4px] border border-[#f1707a]/60 bg-[#fde7e9] px-3 py-2 text-xs font-medium text-[#a4262c] dark:border-[#ff99a4]/40 dark:bg-[#442726] dark:text-[#ff99a4]"
              role="alert"
            >
              {{ errorMessage }}
            </div>

            <div class="space-y-2.5">
              <button
                v-for="acc in contextSelection.accounts"
                :key="acc.user_id"
                type="button"
                class="group flex w-full items-center justify-between gap-3 rounded-[6px] border border-black/[0.1] bg-[#f9f9f9] p-3.5 text-left transition hover:border-[#0067c0] hover:bg-[#eff6fc] dark:border-white/[0.1] dark:bg-[#232323] dark:hover:border-[#60cdff] dark:hover:bg-[#323232]"
                :disabled="auth.loading"
                @click="handleSelectAccount(acc)"
              >
                <div class="flex min-w-0 items-center gap-3">
                  <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-[6px] bg-[#0067c0]/10 text-[#0067c0] dark:bg-[#60cdff]/15 dark:text-[#60cdff]">
                    <Building2 class="h-5 w-5" />
                  </div>
                  <div class="min-w-0">
                    <div class="truncate text-sm font-semibold text-[#1a1a1a] dark:text-white">
                      {{ acc.school_name }}
                      <span v-if="acc.school_city" class="font-normal text-[#666] dark:text-[#9e9e9e]">· {{ acc.school_city }}</span>
                    </div>
                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs">
                      <span class="rounded-[3px] bg-[#0067c0] px-1.5 py-0.5 text-[11px] font-semibold text-white dark:bg-[#0078d4]">
                        {{ t(`roles.${acc.role}`) }}
                      </span>
                      <span class="text-[#5c5c5c] dark:text-[#b0b0b0]">{{ acc.full_name }}</span>
                    </div>
                  </div>
                </div>
                <ArrowRight class="h-4 w-4 shrink-0 text-[#0067c0] transition-transform group-hover:translate-x-0.5 dark:text-[#60cdff]" />
              </button>
            </div>
          </template>

          <!-- STEP 1: PHONE + PASSWORD LOGIN -->
          <template v-else>
            <div class="mb-5">
              <h2 class="text-xl font-semibold text-[#1a1a1a] dark:text-white">{{ t('auth.loginTitle') }}</h2>
              <p class="mt-0.5 text-xs text-[#5c5c5c] dark:text-[#a8a8a8]">{{ t('auth.loginSubtitle') }}</p>
            </div>

            <div
              v-if="errorMessage"
              class="mb-4 rounded-[4px] border border-[#f1707a]/60 bg-[#fde7e9] px-3 py-2 text-xs font-medium text-[#a4262c] dark:border-[#ff99a4]/40 dark:bg-[#442726] dark:text-[#ff99a4]"
              role="alert"
            >
              {{ errorMessage }}
            </div>

            <form class="space-y-4" @submit.prevent="handleSubmit">
              <div>
                <label for="phone" class="mb-1.5 block text-[12px] font-semibold text-[#1a1a1a] dark:text-[#e5e5e5]">
                  {{ t('auth.phone') }}
                </label>
                <div class="relative">
                  <Phone class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-[#707070]" />
                  <input
                    id="phone"
                    v-model="phone"
                    type="tel"
                    required
                    autocomplete="tel"
                    placeholder="05XX XXX XX XX"
                    class="input-field pl-9 font-mono"
                  />
                </div>
              </div>

              <div>
                <label for="password" class="mb-1.5 block text-[12px] font-semibold text-[#1a1a1a] dark:text-[#e5e5e5]">
                  {{ t('auth.password') }}
                </label>
                <div class="relative">
                  <Lock class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-[#707070]" />
                  <input
                    id="password"
                    v-model="password"
                    type="password"
                    required
                    autocomplete="current-password"
                    placeholder="••••••••"
                    class="input-field pl-9"
                  />
                </div>
              </div>

              <div class="pt-1">
                <button type="submit" class="btn-primary w-full py-2.5" :disabled="auth.loading">
                  <span>{{ auth.loading ? t('auth.signingIn') : t('auth.signIn') }}</span>
                  <ArrowRight v-if="!auth.loading" class="h-4 w-4" />
                </button>
              </div>
            </form>

            <!-- Windows Account Quick-Pick List -->
            <div class="mt-6 border-t border-black/[0.08] pt-4 dark:border-white/[0.08]">
              <p class="mb-2 text-[11px] font-semibold text-[#5c5c5c] dark:text-[#a8a8a8]">
                {{ t('auth.demoAccounts') }} (Parola: Demo1234!)
              </p>
              <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-3">
                <button
                  v-for="demo in demoUsers"
                  :key="demo.phone"
                  type="button"
                  class="flex items-center gap-2 rounded-[4px] border border-black/[0.09] bg-[#f9f9f9] px-2.5 py-2 text-left transition hover:border-[#0067c0]/60 hover:bg-[#eff6fc] dark:border-white/[0.08] dark:bg-[#232323] dark:hover:border-[#60cdff]/50 dark:hover:bg-[#323232]"
                  @click="fillDemo(demo.phone)"
                >
                  <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', demo.dot]" />
                  <div class="min-w-0">
                    <div class="truncate text-[12px] font-semibold text-[#1a1a1a] dark:text-[#f3f3f3]">{{ demo.label }}</div>
                    <div class="truncate font-mono text-[10px] text-[#666] dark:text-[#9e9e9e]">{{ demo.phone }}</div>
                  </div>
                </button>
              </div>
            </div>
          </template>
        </div>
      </div>

      <!-- Window Status Footer -->
      <div class="flex h-7 items-center justify-between border-t border-black/[0.07] bg-[#f3f3f3] px-3 text-[11px] text-[#5c5c5c] dark:border-white/[0.07] dark:bg-[#202020] dark:text-[#9e9e9e]">
        <span>OptikAnaliz Kurumsal Sürüm</span>
        <span>Telefon ile Güvenli Giriş · Çoklu Kurum Desteği</span>
      </div>
    </div>
  </div>
</template>
