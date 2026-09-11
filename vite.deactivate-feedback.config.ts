import { defineConfig, type Plugin } from 'vite';
import { fileURLToPath, URL } from 'node:url';

/**
 * Standalone deactivation survey bundle for plugins.php.
 * Keep separate from the admin SPA so deactivate does not load React.
 */
function wrapEntryInIife(): Plugin {
  return {
    name: 'wpapm-wrap-iife',
    enforce: 'post',
    generateBundle(_outputOptions, bundle) {
      for (const item of Object.values(bundle)) {
        if (item.type === 'chunk' && item.isEntry) {
          item.code = `(function(){\n${item.code}\n})();`;
        }
      }
    },
  };
}

export default defineConfig({
  base: './',
  plugins: [wrapEntryInIife()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
    },
  },
  define: {
    'process.env.NODE_ENV': JSON.stringify('production'),
  },
  build: {
    outDir: 'build',
    emptyOutDir: false,
    cssCodeSplit: false,
    rollupOptions: {
      input: {
        'deactivate-feedback': 'resources/js/deactivate-feedback/main.ts',
      },
      output: {
        entryFileNames: 'deactivate-feedback.js',
        assetFileNames: (assetInfo) => {
          if (assetInfo.names?.some((name) => name.endsWith('.css'))) {
            return 'deactivate-feedback.css';
          }
          if (assetInfo.names?.some((name) => name.endsWith('.woff2'))) {
            return 'fonts/[name][extname]';
          }
          return '[name][extname]';
        },
        inlineDynamicImports: true,
      },
    },
  },
});
