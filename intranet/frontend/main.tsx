import React from 'react'
import {createRoot} from 'react-dom/client'
import {HashRouter} from 'react-router-dom'
import {QueryClient,QueryClientProvider} from '@tanstack/react-query'
import {Toaster} from 'sonner'
import '@fontsource/noto-sans-thai/400.css'
import '@fontsource/noto-sans-thai/600.css'
import '@fontsource/noto-sans-thai/700.css'
import '@fontsource/sarabun/400.css'
import '@fontsource/sarabun/700.css'
import './base.css'
import App from './staff'
createRoot(document.getElementById('root')!).render(<HashRouter><QueryClientProvider client={new QueryClient()}><App/><Toaster richColors /></QueryClientProvider></HashRouter>)

