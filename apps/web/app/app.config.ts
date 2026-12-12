export default defineAppConfig({
  ui: {
    modal: {
      slots: {
        overlay: 'bg-slate-950/25 backdrop-blur-sm',
        content: 'max-h-[calc(100dvh-2rem)] rounded-xl',
        footer: 'justify-end'
      }
    },
    colors: {
      primary: 'green',
      neutral: 'slate'
    }
  }
})
