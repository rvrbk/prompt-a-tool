<script setup>
import { ref, inject, watch, computed } from 'vue'
import axios from 'axios'
import useAuth from '../../composables/useAuth.js'
import SignInRequired from './SignInRequired.vue'
import { formatDate } from './formatters.js'

const { t, currentLanguage } = inject('translations')
const { user, loaded } = useAuth()

const tokens = ref([])
const mcpUrl = ref('')
const requestsPerHour = ref(0)
const name = ref('')
const creating = ref(false)
const error = ref(false)
const newToken = ref(null)
const copied = ref('')

const connectCommand = computed(
  () => `claude mcp add --transport http prompt-a-tool ${mcpUrl.value} --header "Authorization: Bearer ${newToken.value ?? '<your token>'}"`,
)

const load = async () => {
  error.value = false
  try {
    const { data } = await axios.get('/api/account/tokens')
    tokens.value = data.tokens
    mcpUrl.value = data.mcp_url
    requestsPerHour.value = data.requests_per_hour
  } catch {
    error.value = true
  }
}

const create = async () => {
  if (!name.value.trim() || creating.value) return
  creating.value = true
  error.value = false
  try {
    const { data } = await axios.post('/api/account/tokens', { name: name.value.trim() })
    newToken.value = data.token
    name.value = ''
    await load()
  } catch {
    error.value = true
  } finally {
    creating.value = false
  }
}

const revoke = async (id) => {
  try {
    await axios.delete(`/api/account/tokens/${id}`)
    tokens.value = tokens.value.filter((token) => token.id !== id)
  } catch {
    error.value = true
  }
}

const copy = async (key, text) => {
  await navigator.clipboard.writeText(text)
  copied.value = key
  setTimeout(() => (copied.value = ''), 2000)
}

watch(
  () => user.value?.id,
  (id) => {
    tokens.value = []
    newToken.value = null
    if (id) load()
  },
  { immediate: true },
)
</script>

<template>
  <div class="p-4 sm:p-6">
    <div class="px-0 sm:px-2 py-4 border-b border-gray-100 mb-6">
      <h1 class="text-2xl font-bold text-gray-900">{{ t('accessTokens') }}</h1>
      <p class="text-gray-600 mt-1 text-sm">{{ t('accessTokensSubtitle') }}</p>
    </div>

    <div v-if="!loaded" class="h-24 rounded-xl bg-gray-100 animate-pulse" aria-hidden="true"></div>

    <SignInRequired v-else-if="!user" />

    <div v-else class="space-y-6">
      <p v-if="error" role="alert" class="text-sm text-red-600">{{ t('accessTokensError') }}</p>

      <section>
        <h2 class="text-sm font-semibold text-gray-900">{{ t('accessTokensServer') }}</h2>
        <div class="mt-2 flex items-center gap-2">
          <code class="flex-1 min-w-0 truncate rounded-lg bg-gray-50 border border-gray-100 px-3 py-2 text-sm">{{ mcpUrl }}</code>
          <button type="button" @click="copy('url', mcpUrl)" class="px-3 py-2 rounded-lg border border-gray-200 text-sm text-gray-700 hover:bg-gray-50">
            {{ copied === 'url' ? t('accessTokensCopied') : t('accessTokensCopy') }}
          </button>
        </div>
        <p class="mt-2 text-xs text-gray-500">{{ t('accessTokensLimit').replace(':count', requestsPerHour) }}</p>
      </section>

      <section>
        <h2 class="text-sm font-semibold text-gray-900">{{ t('accessTokensCreate') }}</h2>
        <form class="mt-2 flex flex-col sm:flex-row gap-2" @submit.prevent="create">
          <input
            v-model="name"
            type="text"
            maxlength="100"
            :placeholder="t('accessTokensName')"
            class="flex-1 rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-400"
          />
          <button
            type="submit"
            :disabled="creating || !name.trim()"
            class="px-4 py-2 rounded-lg bg-gray-900 text-white text-sm font-medium hover:bg-gray-800 disabled:opacity-50"
          >
            {{ creating ? t('accessTokensCreating') : t('accessTokensCreate') }}
          </button>
        </form>
      </section>

      <section v-if="newToken" class="rounded-xl border border-amber-200 bg-amber-50 p-4" role="status">
        <h2 class="text-sm font-semibold text-gray-900">{{ t('accessTokensNewTitle') }}</h2>
        <p class="mt-1 text-xs text-gray-600">{{ t('accessTokensNewBody') }}</p>
        <div class="mt-3 flex items-center gap-2">
          <code class="flex-1 min-w-0 break-all rounded-lg bg-white border border-amber-100 px-3 py-2 text-sm">{{ newToken }}</code>
          <button type="button" @click="copy('token', newToken)" class="px-3 py-2 rounded-lg border border-amber-200 bg-white text-sm text-gray-700 hover:bg-gray-50">
            {{ copied === 'token' ? t('accessTokensCopied') : t('accessTokensCopy') }}
          </button>
        </div>
        <h3 class="mt-4 text-xs font-semibold text-gray-900">{{ t('accessTokensConnect') }}</h3>
        <div class="mt-1 flex items-start gap-2">
          <code class="flex-1 min-w-0 break-all rounded-lg bg-white border border-amber-100 px-3 py-2 text-xs">{{ connectCommand }}</code>
          <button type="button" @click="copy('command', connectCommand)" class="px-3 py-2 rounded-lg border border-amber-200 bg-white text-sm text-gray-700 hover:bg-gray-50">
            {{ copied === 'command' ? t('accessTokensCopied') : t('accessTokensCopy') }}
          </button>
        </div>
        <button type="button" @click="newToken = null" class="mt-3 text-sm font-medium text-gray-900 underline">{{ t('accessTokensDismiss') }}</button>
      </section>

      <section>
        <h2 class="text-sm font-semibold text-gray-900">{{ t('accessTokensListTitle') }}</h2>
        <p v-if="tokens.length === 0" class="mt-2 text-sm text-gray-500">{{ t('accessTokensEmpty') }}</p>
        <ul v-else class="mt-2 divide-y divide-gray-100 rounded-xl border border-gray-100">
          <li v-for="token in tokens" :key="token.id" class="flex items-center justify-between gap-3 px-4 py-3">
            <div class="min-w-0">
              <p class="text-sm font-medium text-gray-900 truncate">{{ token.name }}</p>
              <p class="text-xs text-gray-500">
                {{ t('accessTokensLastUsed') }}:
                {{ token.last_used_at ? formatDate(token.last_used_at, currentLanguage) : t('accessTokensNeverUsed') }}
              </p>
            </div>
            <button type="button" @click="revoke(token.id)" class="px-3 py-1.5 rounded-lg text-sm text-red-600 hover:bg-red-50">
              {{ t('accessTokensRevoke') }}
            </button>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>
