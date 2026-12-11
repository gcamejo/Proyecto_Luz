import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import React from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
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
    assert.match(source, /\/comenzar-yoga/)
    assert.match(source, /\/muebles-led/)
  }
  assert.match(read('public/sitemap.xml'), /https:\/\/untoquedeluz\.com\.ar\/muebles-led/)
  assert.match(read('src/Styles/MueblesLed.css'), /@media \(max-width: 760px\)/)
  assert.match(read('src/Styles/MueblesLed.css'), /:focus-visible/)
})

test('furniture page renders honest catalog content and only valid configured WhatsApp links', async () => {
  const renderPage = async number => {
    const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true }, appType: 'custom' })
    try {
      server.config.env.VITE_WHATSAPP_NUMBER = number
      const { default: MueblesLed } = await server.ssrLoadModule('/src/pages/MueblesLed.jsx')
      return renderToStaticMarkup(React.createElement(StaticRouter, { location: '/muebles-led' }, React.createElement(MueblesLed)))
    } finally {
      await server.close()
    }
  }

  const withoutNumber = await renderPage(undefined)
  assert.match(withoutNumber, /Catálogo de muebles LED/)
  assert.match(withoutNumber, /no contamos con imágenes ni detalles de piezas/)
  assert.match(withoutNumber, /disponibilidad se confirman en cada consulta/)
  assert.match(withoutNumber, /id="catalogo-led"/)
  assert.doesNotMatch(withoutNumber, /wa\.me/)

  const invalidNumber = await renderPage('+5491123456789')
  assert.doesNotMatch(invalidNumber, /wa\.me/)

  const withNumber = await renderPage('5491123456789')
  assert.match(withNumber, /https:\/\/wa\.me\/5491123456789\?text=/)
  assert.match(withNumber, /target="_blank" rel="noopener noreferrer"/)
  assert.match(withNumber, /Consultar por WhatsApp/)
})
