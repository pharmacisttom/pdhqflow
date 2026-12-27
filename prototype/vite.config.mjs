import react from '@vitejs/plugin-react'
import {defineConfig} from 'vite'
export default defineConfig({plugins:[react()],base:'./',build:{rollupOptions:{input:'main.tsx',output:{entryFileNames:'app.js',assetFileNames:a=>a.name?.endsWith('.css')?'app.css':'assets/[name]-[hash][extname]'}}}})
