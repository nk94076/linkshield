/** Build: npx tailwindcss@3 -i resources/app.css -o public/assets/app.css --minify */
module.exports = {
  content: ['./src/**/*.php'],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Inter', 'system-ui', '-apple-system', 'Segoe UI', 'sans-serif'],
        mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'monospace'],
      },
      colors: {
        ink: { 950: '#09090b', 925: '#0c0c0f', 900: '#111114', 850: '#16161a' },
      },
      borderColor: { line: 'rgba(255,255,255,.07)', 'line-strong': 'rgba(255,255,255,.12)' },
    },
  },
};
