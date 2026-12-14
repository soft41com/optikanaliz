<script setup>
import { computed, onMounted, ref } from 'vue'
import { sharingApi } from '@/api/sharing'
import { useUiStore } from '@/stores/ui'
import {
  Save,
  ShieldCheck,
  CheckCircle2,
  AlertTriangle,
  Send,
  RefreshCw,
  Lock,
  Info,
} from 'lucide-vue-next'

const emit = defineEmits(['updated'])
const ui = useUiStore()

const loading = ref(true)
const saving = ref(false)
const testing = ref(false)
const testPhone = ref('')
const testResult = ref(null)
const serverConfig = ref(null)

const form = ref({
  provider: 'mock',
  sender_header: '',
  is_active: true,
  credentials: {
    usercode: '',
    password: '',
    api_id: '',
    api_key: '',
    key: '',
    hash: '',
    username: '',
  },
  extra: {
    message_content_type: 'bilgi',
    iys: '0',
  },
})

const providers = [
  {
    id: 'netgsm',
    name: 'Netgsm',
    subtitle: 'REST API v2 (Basic Auth)',
    endpoint: 'https://api.netgsm.com.tr/sms/rest/v2/send',
    tip: 'Netgsm Online İşlemler > Abonelik > Alt Kullanıcılar bölümünden API erişimi açık alt kullanıcı şifresi ve onaylı SMS başlığınızı girin.',
  },
  {
    id: 'vatansms',
    name: 'VatanSMS',
    subtitle: 'JSON REST API v1 (1toN)',
    endpoint: 'https://api.vatansms.net/api/v1/1toN',
    tip: 'VatanSMS panelinizden alacağınız API ID, API Key ve onaylı orjinatör (başlık) bilgilerinizi girin.',
  },
  {
    id: 'iletimerkezi',
    name: 'İleti Merkezi',
    subtitle: 'JSON REST API v1 (Key + Hash)',
    endpoint: 'https://api.iletimerkezi.com/v1/send-sms/json',
    tip: 'İleti Merkezi panelinde Ayarlar > Güvenlik > Erişim İzinleri altından "API kullanımına izin ver" seçeneğini aktif edin.',
  },
  {
    id: 'verimor',
    name: 'Verimor',
    subtitle: 'SMS API v2 (send.json)',
    endpoint: 'https://sms.verimor.com.tr/v2/send.json',
    tip: 'Verimor OİM > SMS Ayarları bölümünden API şifrenizi alın ve sunucu IP adresinizi izinli IP listesine ekleyin.',
  },
  {
    id: 'mock',
    name: 'Test / Simülasyon',
    subtitle: 'Gerçek SMS göndermez',
    endpoint: 'Yerel simülasyon',
    tip: 'Canlı SMS aboneliğinizi bağlamadan önce sistem içi testler için kullanabilirsiniz.',
  },
]

const activeProviderMeta = computed(
  () => providers.find((p) => p.id === form.value.provider) || providers[4]
)

async function loadConfig() {
  loading.value = true
  try {
    const cfg = await sharingApi.getSmsConfig()
    serverConfig.value = cfg
    form.value.provider = cfg.provider || 'mock'
    form.value.sender_header = cfg.sender_header || ''
    form.value.is_active = cfg.is_active !== false
    form.value.credentials = {
      usercode: cfg.credentials?.usercode || '',
      password: '',
      api_id: cfg.credentials?.api_id || '',
      api_key: '',
      key: cfg.credentials?.key || '',
      hash: '',
      username: cfg.credentials?.username || '',
    }
    form.value.extra = {
      message_content_type: cfg.extra?.message_content_type || 'bilgi',
      iys: cfg.extra?.iys || '0',
    }
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'SMS yapılandırması yüklenemedi.', 'error')
  } finally {
    loading.value = false
  }
}

async function saveConfig() {
  saving.value = true
  testResult.value = null
  try {
    const creds = {}
    if (form.value.provider === 'netgsm') {
      creds.usercode = form.value.credentials.usercode
      if (form.value.credentials.password) creds.password = form.value.credentials.password
    } else if (form.value.provider === 'vatansms') {
      creds.api_id = form.value.credentials.api_id
      if (form.value.credentials.api_key) creds.api_key = form.value.credentials.api_key
    } else if (form.value.provider === 'iletimerkezi') {
      creds.key = form.value.credentials.key
      if (form.value.credentials.hash) creds.hash = form.value.credentials.hash
    } else if (form.value.provider === 'verimor') {
      creds.username = form.value.credentials.username
      if (form.value.credentials.password) creds.password = form.value.credentials.password
    }

    const saved = await sharingApi.updateSmsConfig({
      provider: form.value.provider,
      sender_header: form.value.sender_header,
      is_active: form.value.is_active,
      credentials: creds,
      extra: form.value.extra,
    })
    serverConfig.value = saved
    // Clear secret input fields after encrypted save
    form.value.credentials.password = ''
    form.value.credentials.api_key = ''
    form.value.credentials.hash = ''
    ui.notify('Okulunuzun SMS yapılandırması şifrelenerek kaydedildi.', 'success')
    emit('updated', saved)
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'SMS yapılandırması kaydedilemedi.', 'error')
  } finally {
    saving.value = false
  }
}

async function runTest(withPhone = false) {
  testing.value = true
  testResult.value = null
  try {
    const res = await sharingApi.testSmsConfig(withPhone ? testPhone.value : '')
    testResult.value = res
    ui.notify(res.message, res.ok ? 'success' : 'error')
    await loadConfig()
  } catch (err) {
    ui.notify(err.response?.data?.error?.message || 'Bağlantı testi başarısız.', 'error')
  } finally {
    testing.value = false
  }
}

onMounted(loadConfig)
</script>

<template>
  <div v-if="loading" class="card p-8 text-center text-sm text-slate-400">SMS yapılandırması yükleniyor...</div>

  <div v-else class="space-y-5">
    <!-- Provider Selection Grid -->
    <div class="card space-y-4 p-5">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-white">Okul SMS Sağlayıcı Yapılandırması</h3>
          <p class="mt-0.5 text-xs text-slate-500">
            Her okul kendi SMS aboneliğini bağlayarak gönderim yapar. API şifre ve anahtarlarınız AES-256-GCM ile şifrelenerek saklanır.
          </p>
        </div>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">
          <Lock class="h-3.5 w-3.5" /> Şifreli Saklama
        </span>
      </div>

      <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-5">
        <button
          v-for="p in providers"
          :key="p.id"
          type="button"
          :class="[
            'rounded-2xl border p-3.5 text-left transition-all',
            form.provider === p.id
              ? 'border-brand-500 bg-brand-50/80 ring-2 ring-brand-500/30 dark:border-brand-400 dark:bg-brand-950/50'
              : 'border-slate-200 bg-white hover:border-brand-300 dark:border-slate-800 dark:bg-slate-900/60',
          ]"
          @click="form.provider = p.id"
        >
          <div class="flex items-center justify-between">
            <span class="text-sm font-bold text-slate-900 dark:text-white">{{ p.name }}</span>
            <CheckCircle2 v-if="form.provider === p.id" class="h-4 w-4 text-brand-600 dark:text-brand-400" />
          </div>
          <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">{{ p.subtitle }}</div>
        </button>
      </div>

      <!-- Provider info tip -->
      <div class="flex items-start gap-2.5 rounded-xl bg-slate-50 p-3 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
        <Info class="mt-0.5 h-4 w-4 shrink-0 text-brand-500" />
        <div>
          <div class="font-semibold">{{ activeProviderMeta.name }} · <code class="font-mono text-[11px]">{{ activeProviderMeta.endpoint }}</code></div>
          <p class="mt-0.5 text-slate-500 dark:text-slate-400">{{ activeProviderMeta.tip }}</p>
        </div>
      </div>

      <!-- Dynamic Credential Inputs -->
      <form class="space-y-4 pt-1" @submit.prevent="saveConfig">
        <!-- NETGSM -->
        <div v-if="form.provider === 'netgsm'" class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Kullanıcı Kodu (Abone No) *</label>
            <input v-model="form.credentials.usercode" required placeholder="850xxxxxxx" class="input-field font-mono" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">
              API Alt Kullanıcı Şifresi
              <span v-if="serverConfig?.provider === 'netgsm' && serverConfig?.secret_status?.has_password" class="text-emerald-600">
                (Kayıtlı: {{ serverConfig.credentials.password_masked }})
              </span>
            </label>
            <input
              v-model="form.credentials.password"
              type="password"
              :required="!(serverConfig?.provider === 'netgsm' && serverConfig?.secret_status?.has_password)"
              placeholder="Değiştirmek için yeni şifre girin"
              class="input-field"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Onaylı SMS Başlığı (msgheader) *</label>
            <input v-model="form.sender_header" required maxlength="64" placeholder="ORNEKOKUL" class="input-field font-mono uppercase" />
          </div>
        </div>

        <!-- VATANSMS -->
        <div v-else-if="form.provider === 'vatansms'" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">API ID *</label>
            <input v-model="form.credentials.api_id" required placeholder="VatanSMS API ID" class="input-field font-mono" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">
              API Key
              <span v-if="serverConfig?.provider === 'vatansms' && serverConfig?.secret_status?.has_api_key" class="text-emerald-600">
                ({{ serverConfig.credentials.api_key_masked }})
              </span>
            </label>
            <input
              v-model="form.credentials.api_key"
              type="password"
              :required="!(serverConfig?.provider === 'vatansms' && serverConfig?.secret_status?.has_api_key)"
              placeholder="Değiştirmek için yeni API Key girin"
              class="input-field"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Onaylı Başlık (sender) *</label>
            <input v-model="form.sender_header" required maxlength="64" placeholder="ORNEKOKUL" class="input-field font-mono uppercase" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">İçerik Tipi</label>
            <select v-model="form.extra.message_content_type" class="input-field">
              <option value="bilgi">Bilgilendirme (bilgi)</option>
              <option value="ticari">Ticari (ticari)</option>
            </select>
          </div>
        </div>

        <!-- İLETİ MERKEZİ -->
        <div v-else-if="form.provider === 'iletimerkezi'" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">API Key *</label>
            <input v-model="form.credentials.key" required placeholder="İleti Merkezi API Key" class="input-field font-mono" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">
              API Hash
              <span v-if="serverConfig?.provider === 'iletimerkezi' && serverConfig?.secret_status?.has_hash" class="text-emerald-600">
                ({{ serverConfig.credentials.hash_masked }})
              </span>
            </label>
            <input
              v-model="form.credentials.hash"
              type="password"
              :required="!(serverConfig?.provider === 'iletimerkezi' && serverConfig?.secret_status?.has_hash)"
              placeholder="Değiştirmek için yeni API Hash girin"
              class="input-field"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Onaylı Başlık (sender) *</label>
            <input v-model="form.sender_header" required maxlength="64" placeholder="ORNEKOKUL" class="input-field font-mono uppercase" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">İYS Kontrolü</label>
            <select v-model="form.extra.iys" class="input-field">
              <option value="0">Kapalı (Bilgilendirme — 0)</option>
              <option value="1">Açık (İYS Kontrollü — 1)</option>
            </select>
          </div>
        </div>

        <!-- VERİMOR -->
        <div v-else-if="form.provider === 'verimor'" class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Kullanıcı Adı (90850...) *</label>
            <input v-model="form.credentials.username" required placeholder="90850xxxxxxx" class="input-field font-mono" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">
              API Şifresi
              <span v-if="serverConfig?.provider === 'verimor' && serverConfig?.secret_status?.has_password" class="text-emerald-600">
                ({{ serverConfig.credentials.password_masked }})
              </span>
            </label>
            <input
              v-model="form.credentials.password"
              type="password"
              :required="!(serverConfig?.provider === 'verimor' && serverConfig?.secret_status?.has_password)"
              placeholder="Verimor OİM API Şifresi"
              class="input-field"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600 dark:text-slate-300">Gönderici Başlığı (source_addr)</label>
            <input v-model="form.sender_header" maxlength="64" placeholder="ORNEKOKUL (opsiyonel)" class="input-field font-mono uppercase" />
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
          <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200">
            <input v-model="form.is_active" type="checkbox" class="rounded text-brand-600" />
            Bu SMS yapılandırması aktif
          </label>
          <button type="submit" class="btn-primary text-xs" :disabled="saving">
            <Save class="h-4 w-4" /> {{ saving ? 'Kaydediliyor...' : 'SMS Ayarlarını Kaydet' }}
          </button>
        </div>
      </form>
    </div>

    <!-- Live Connection & Test SMS Card -->
    <div class="card space-y-4 p-5">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 class="text-sm font-bold text-slate-900 dark:text-white">Bağlantı, Bakiye &amp; Test SMS Doğrulama</h4>
          <p class="text-xs text-slate-500">
            Ayarları kaydettikten sonra doğrudan seçili sağlayıcı üzerinden bakiye sorgulayabilir veya kendi numaranıza test SMS'i gönderebilirsiniz.
          </p>
        </div>
        <span v-if="serverConfig?.last_tested_at" class="text-[11px] text-slate-500">
          Son test: <strong>{{ serverConfig.last_tested_at }}</strong>
        </span>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="btn-secondary text-xs" :disabled="testing" @click="runTest(false)">
          <RefreshCw :class="['h-4 w-4', testing ? 'animate-spin' : '']" />
          <span>Bağlantı &amp; Bakiye Sorgula</span>
        </button>

        <div class="flex flex-1 flex-wrap items-center gap-2 sm:max-w-md">
          <input
            v-model="testPhone"
            placeholder="Test GSM: 05XXXXXXXXX"
            class="input-field flex-1 py-1.5 text-xs font-mono"
          />
          <button
            type="button"
            class="btn-primary py-1.5 text-xs"
            :disabled="testing || !testPhone.trim()"
            @click="runTest(true)"
          >
            <Send class="h-3.5 w-3.5" /> Test SMS Gönder
          </button>
        </div>
      </div>

      <div
        v-if="testResult"
        :class="[
          'flex items-start gap-2.5 rounded-xl p-3 text-xs font-semibold',
          testResult.ok
            ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200'
            : 'bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200',
        ]"
      >
        <ShieldCheck v-if="testResult.ok" class="mt-0.5 h-4 w-4 shrink-0" />
        <AlertTriangle v-else class="mt-0.5 h-4 w-4 shrink-0" />
        <div>
          <div>{{ testResult.message }}</div>
          <div v-if="testResult.balance" class="mt-0.5 font-mono text-[11px]">Bakiye: {{ testResult.balance }}</div>
        </div>
      </div>

      <div v-else-if="serverConfig?.last_test_status" class="text-xs text-slate-500">
        Son test sonucu: <strong class="text-slate-700 dark:text-slate-300">{{ serverConfig.last_test_status }}</strong>
      </div>
    </div>
  </div>
</template>
