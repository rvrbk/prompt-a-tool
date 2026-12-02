import { createRouter, createWebHistory } from 'vue-router'
import Questionnaire from './components/Questionnaire.vue'
import { SUPPORTED_LANGUAGES, translations } from './composables/useTranslations.js'

// Helper function to get current language from storage
const getCurrentLanguage = () => {
  const storedLang = localStorage.getItem('prompt-generator-lang')
  if (storedLang && SUPPORTED_LANGUAGES[storedLang]) {
    return storedLang
  }
  
  // Try to get from cookie
  const cookies = document.cookie.split(';').reduce((acc, cookie) => {
    const [key, value] = cookie.trim().split('=')
    acc[key] = value
    return acc
  }, {})
  
  if (cookies['prompt-generator-lang'] && SUPPORTED_LANGUAGES[cookies['prompt-generator-lang']]) {
    return cookies['prompt-generator-lang']
  }
  
  // Default to English
  return 'en'
}

// Helper function to translate a key
const translate = (key) => {
  const langCode = getCurrentLanguage()
  const langTranslations = translations[langCode]
  
  if (langTranslations && langTranslations[key]) {
    return langTranslations[key]
  }
  
  // Fallback to English
  if (translations.en && translations.en[key]) {
    return translations.en[key]
  }
  
  return key
}

const routes = [
  {
    path: '/',
    name: 'home',
    component: Questionnaire,
    meta: { title: 'appTitle' }
  },
  {
    path: '/about',
    name: 'about',
    component: () => import('./components/About.vue'),
    meta: { title: 'aboutTitleWithApp' }
  },
  {
    path: '/achievements',
    name: 'achievements',
    component: () => import('./components/Achievements.vue'),
    meta: { title: 'navAchievements' }
  },
  {
    path: '/account/prompts',
    name: 'my-prompts',
    component: () => import('./components/account/MyPrompts.vue'),
    meta: { title: 'myPrompts' }
  },
  {
    path: '/account/access',
    name: 'access-tokens',
    component: () => import('./components/account/AccessTokens.vue'),
    meta: { title: 'accessTokens' }
  },
  {
    path: '/account/prompts/:id(\\d+)',
    name: 'prompt-detail',
    component: () => import('./components/account/PromptDetail.vue'),
    meta: { title: 'myPrompts' }
  }
]

const router = createRouter({
  history: createWebHistory(),
  routes
})

// Update page title with translation
router.afterEach((to) => {
  if (to.meta && to.meta.title) {
    const titleKey = to.meta.title
    
    if (titleKey === 'aboutTitleWithApp') {
      const appTitle = translate('appTitle')
      const aboutTitle = translate('aboutTitle')
      document.title = `${aboutTitle} - ${appTitle}`
    } else {
      document.title = translate(titleKey)
    }
  }
})

export default router
