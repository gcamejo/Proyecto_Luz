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

test('home renders whole-card links to the three proposals', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    const { default: Inicio } = await server.ssrLoadModule('/src/pages/Inicio.jsx')
    const html = renderToStaticMarkup(React.createElement(StaticRouter, { location: '/' }, React.createElement(Inicio)))
    const links = [...html.matchAll(/<a\b[^>]*>[\s\S]*?<\/a>/g)].map(match => match[0])
    assert.equal(links.length, 3)
    assert.match(links[0], /class="inicio-propuesta inicio-propuesta-bienestar"[^>]*href="\/inicio-yoga"/)
    assert.match(links[0], /<h2 id="inicio-yoga">Yoga &amp; Espacio Holistico<\/h2>/)
    assert.match(links[0], /<img class="inicio-propuesta-logo" src="\/imagenes-sitio\/yoga\/logo_yoga\.png" alt=""/)
    assert.match(links[1], /class="inicio-propuesta inicio-propuesta-balance"[^>]*href="\/balance-fitboard"/)
    assert.match(links[1], /<h2 id="inicio-balance">Balance Fitboard<\/h2>/)
    assert.match(links[2], /class="inicio-propuesta inicio-propuesta-led"[^>]*href="\/muebles-led"/)
    assert.match(links[2], /<h2 id="inicio-led">Muebles LED<\/h2>/)
    assert.match(links[2], /<span class="inicio-propuesta-logo inicio-propuesta-logo-led"><img src="\/imagenes-sitio\/muebles-led\/logo_muebles_led\.png" alt=""/)
    assert.match(read('src/pages/App.jsx'), /path="\/comenzar-yoga" element={<YogaProgram\/>}/)
    assert.match(read('src/pages/App.jsx'), /path="\/yoga" element={<YogaProgram\/>}/)
    assert.match(read('src/pages/App.jsx'), /path="\/inicio-yoga" element={<YogaInicio\/>}/)
    assert.match(read('src/pages/App.jsx'), /path="\/muebles-led" element={<MueblesLed\/>}/)
    const css = read('src/Styles/Inicio.css')
    assert.match(css, /\.inicio-propuesta:focus-visible/)
    assert.match(css, /\.inicio-propuesta-logo\s*\{[^}]*position:\s*absolute;[^}]*top:[^;]+;[^}]*right:[^;]+;[^}]*width:[^;]+;[^}]*height:\s*auto;/)
    assert.match(css, /\.inicio-propuesta-logo-led\s*\{[^}]*overflow:\s*hidden;/)
    assert.match(css, /\.inicio-propuesta-logo-led img\s*\{[^}]*width:\s*200%;[^}]*transform:\s*translate\(-25%, -25%\);/)
    assert.match(css, /@media \(max-width: 760px\)[\s\S]*grid-template-columns: 1fr/)
  } finally {
    await server.close()
  }
})

test('holistic therapies are accessible from the menu and identified on their existing page', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: Navbar } = await server.ssrLoadModule('/src/components/Navbar.jsx')
    const { default: Actividades } = await server.ssrLoadModule('/src/pages/Actividades.jsx')
    const store = createStore(() => ({
      usuarioLogueado: { usuarioLogueado: null },
      actividades: { actividades: [], isLoading: false, error: null },
    }))
    const render = element => renderToStaticMarkup(
      React.createElement(Provider, { store },
        React.createElement(StaticRouter, { location: '/actividades' }, element))
    )
    const nav = render(React.createElement(Navbar))
    assert.match(nav, /<a[^>]*class="nav-link site-nav-terapias active"[^>]*href="\/actividades"[^>]*>[\s\S]*?Terapias Holísticas<\/a>/)
    const page = render(React.createElement(Actividades, { admin: false }))
    assert.match(page, /<h1>Terapias Holísticas<\/h1>/)
    assert.match(page, /Próximamente vas a encontrar nuevas terapias holísticas/)
    assert.match(read('src/components/Footer.jsx'), /to='\/actividades'>Terapias Holísticas<\/Link>/)
  } finally {
    await server.close()
  }
})

test('yoga landing presents the original practices and links to the program, activities and account', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    const { default: YogaInicio } = await server.ssrLoadModule('/src/pages/YogaInicio.jsx')
    const render = token => renderToStaticMarkup(
      React.createElement(Provider, { store: createStore(() => ({ token: { token } })) },
        React.createElement(StaticRouter, { location: '/inicio-yoga' }, React.createElement(YogaInicio)))
    )
    const html = render(null)
    for (const text of ['Prácticas para sentirte bien', 'Yoga', 'Constelaciones', 'Sonido y pausa', 'Cuencoterapia']) assert.ok(html.includes(text), text)
    for (const path of ['/comenzar-yoga', '/actividades', '/login']) assert.ok(html.includes(`href="${path}"`), path)
    const therapyLinks = [...html.matchAll(/<a class="terapias-button[^"]*" href="\/actividades">([\s\S]*?)<\/a>/g)]
    assert.equal(therapyLinks.length, 2)
    for (const [, contents] of therapyLinks) assert.match(contents, /<svg[^>]*aria-hidden="true"/)
    assert.match(html, /src="\/imagenes-sitio\/yoga\/principal\.jpg"/)
    assert.doesNotMatch(html, /Clases mensuales vigentes|Registrarme para reservar/)
    assert.match(render('token'), /href="\/perfil"/)
    const css = read('src/Styles/YogaInicio.css')
    assert.match(css, /url\('\/imagenes-sitio\/yoga\/principal\.jpg'\)/)
    assert.match(css, /:focus-visible/)
    assert.match(css, /@media \(max-width: 460px\)[\s\S]*grid-template-columns: 1fr/)
    assert.match(read('src/pages/YogaInicio.jsx'), /window\.scrollTo\(0, 0\)/)
  } finally {
    await server.close()
  }
})

test('yoga retains the other practices and account and activity routes', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: YogaProgram } = await server.ssrLoadModule('/src/pages/YogaProgram.jsx')
    const store = createStore(() => ({ token: { token: null } }))
    const html = renderToStaticMarkup(
      React.createElement(Provider, { store },
        React.createElement(StaticRouter, { location: '/comenzar-yoga' }, React.createElement(YogaProgram)))
    )
    for (const text of ['Constelaciones', 'Sonido y pausa', 'Cuencoterapia']) assert.ok(html.includes(text), text)
    assert.match(html, /Clases mensuales vigentes/)
    assert.match(html, /Registrarme para reservar/)
    assert.doesNotMatch(html, /Prácticas para sentirte bien/)
    for (const path of ['/actividades', '/login', '/cargarFicha?redirect=%2FreservarCiclo']) assert.ok(html.includes(`href="${path}"`), path)
    const therapyLinks = [...html.matchAll(/<a class="terapias-button[^"]*" href="\/actividades">([\s\S]*?)<\/a>/g)]
    assert.equal(therapyLinks.length, 2)
    for (const [, contents] of therapyLinks) assert.match(contents, /<svg[^>]*aria-hidden="true"/)
    assert.doesNotMatch(html, /Muebles LED/i)
    assert.match(read('src/Styles/YogaProgram.css'), /url\('\/imagenes-sitio\/yoga\/principal\.jpg'\)/)
  } finally {
    await server.close()
  }
})
