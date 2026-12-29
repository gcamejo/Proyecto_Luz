import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import React from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { Provider } from 'react-redux'
import { createStore } from 'redux'
import { StaticRouter } from 'react-router-dom/server.js'
import { createServer } from 'vite'

const read = path => readFileSync(new URL(`../${path}`, import.meta.url), 'utf8')

test('public navigation, route and sitemap connect both proposals', () => {
  const app = read('src/pages/App.jsx')
  const home = read('src/pages/Inicio.jsx')
  const nav = read('src/components/Navbar.jsx')
  const footer = read('src/components/Footer.jsx')
  assert.match(app, /path="\/muebles-led" element={<MueblesLed\/>}/)
  for (const source of [home, nav, footer]) {
    assert.match(source, /\/inicio-yoga/)
    assert.match(source, /\/muebles-led/)
  }
  assert.match(read('public/sitemap.xml'), /https:\/\/untoquedeluz\.com\.ar\/muebles-led/)
  assert.match(read('src/Styles/MueblesLed.css'), /@media \(max-width: 760px\)/)
  assert.match(read('src/Styles/MueblesLed.css'), /:focus-visible/)
})

test('furniture navigation shows its decorative logo and active state', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: Navbar } = await server.ssrLoadModule('/src/components/Navbar.jsx')
    const store = createStore(() => ({ usuarioLogueado: { usuarioLogueado: null } }))
    const render = location => renderToStaticMarkup(
      React.createElement(Provider, { store },
        React.createElement(StaticRouter, { location }, React.createElement(Navbar)))
    )
    const link = html => html.match(/<a\b[^>]*href="\/muebles-led"[^>]*>[\s\S]*?<\/a>/)?.[0]
    const inactive = link(render('/'))
    const active = link(render('/muebles-led'))
    assert.ok(inactive)
    assert.match(inactive, /class="nav-link site-nav-led"/)
    assert.match(inactive, /<img src="\/imagenes-sitio\/muebles-led\/logo_muebles_led\.png" alt=""/)
    assert.match(inactive, /Muebles LED/)
    assert.match(active, /class="nav-link site-nav-led active"/)
    assert.match(active, /aria-current="page"/)
    assert.match(read('src/Styles/Navbar.css'), /\.site-navbar \.nav-link\.site-nav-led:focus-visible/)
  } finally {
    await server.close()
  }
})

test('furniture page renders honest catalog content and only valid configured WhatsApp links', async () => {
  const renderPage = async number => {
    const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
    try {
      server.config.env.VITE_WHATSAPP_NUMBER = number
      const { default: MueblesLed } = await server.ssrLoadModule('/src/pages/MueblesLed.jsx')
      return renderToStaticMarkup(React.createElement(StaticRouter, { location: '/muebles-led' }, React.createElement(MueblesLed)))
    } finally {
      await server.close()
    }
  }

  const withoutNumber = await renderPage(undefined)
  assert.match(withoutNumber, /<h2 id="led-catalog-title">Muebles LED en nuestros eventos<\/h2>/)
  assert.match(withoutNumber, /Estamos completando el catálogo/)
  assert.match(withoutNumber, /src="\/imagenes-sitio\/muebles-led\/celebraciones\.jpg"/)
  assert.match(withoutNumber, /src="\/imagenes-sitio\/muebles-led\/eventos\.jpg"/)
  assert.match(withoutNumber, /id="catalogo-led"/)
  assert.doesNotMatch(withoutNumber, /wa\.me/)

  const invalidNumber = await renderPage('+5491123456789')
  assert.doesNotMatch(invalidNumber, /wa\.me/)

  const withNumber = await renderPage('5491123456789')
  assert.match(withNumber, /https:\/\/wa\.me\/5491123456789\?text=/)
  assert.match(withNumber, /target="_blank" rel="noopener noreferrer"/)
  assert.match(withNumber, /Consultar por WhatsApp/)
})
