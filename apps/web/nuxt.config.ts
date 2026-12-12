export default defineNuxtConfig({
  modules: [
    '@nuxt/eslint',
    '@nuxt/ui',
    '@pinia/nuxt',
    '@vueuse/nuxt'
  ],
  devtools: {
    enabled: false
  },
  app: {
    head: { viewport: 'width=device-width, initial-scale=1, viewport-fit=cover' }
  },
  css: ['~/assets/css/main.css', '~/assets/css/clinic-tablet.css'],
  colorMode: { preference: 'light', fallback: 'light' },
  runtimeConfig: {
    public: {
      apiBaseUrl: '',
      reverbAppKey: '',
      reverbHost: 'localhost',
      reverbPort: '8080',
      reverbScheme: 'http'
    }
  },
  compatibilityDate: '2026-06-30',
  eslint: {
    config: {
      stylistic: {
        commaDangle: 'never',
        braceStyle: '1tbs'
      }
    }
  }
})
