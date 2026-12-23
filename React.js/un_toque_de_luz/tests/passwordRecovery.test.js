import assert from 'node:assert/strict'
import test from 'node:test'
import React from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { Provider } from 'react-redux'
import { createStore } from 'redux'
import { StaticRouter } from 'react-router-dom/server.js'
import { createServer } from 'vite'
import { resolveSeo } from '../src/utils/seo.js'

test('password recovery shows request, reset and incomplete-link states', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  const previousLocation = globalThis.location
  try {
    globalThis.location = { origin: 'https://example.test' }
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: PasswordRecovery } = await server.ssrLoadModule('/src/pages/PasswordRecovery.jsx')
    const { default: LegalConsentGate } = await server.ssrLoadModule('/src/components/LegalConsentGate.jsx')
    const render = (mode, location) => renderToStaticMarkup(
      React.createElement(StaticRouter, { location }, React.createElement(PasswordRecovery, { mode }))
    )
    const request = render('request', '/olvide-contrasena?redirect=%2FreservarCiclo')
    assert.match(request, /Correo electrónico/)
    assert.match(request, /Enviar enlace/)
    assert.match(request, /href="\/login\?redirect=%2FreservarCiclo"/)

    const reset = render('reset', '/recuperar-contrasena?token=test-token&email=ana%40example.test')
    assert.match(reset, /Nueva contraseña/)
    assert.match(reset, /Confirmar contraseña/)
    assert.match(reset, /Guardar contraseña/)
    assert.doesNotMatch(reset, /test-token|ana@example\.test/)

    const incomplete = render('reset', '/recuperar-contrasena')
    assert.match(incomplete, /El enlace está incompleto/)
    assert.match(incomplete, /Solicitar otro enlace/)
    assert.doesNotMatch(incomplete, /Guardar contraseña/)

    for (const path of ['/olvide-contrasena', '/recuperar-contrasena']) {
      const store = createStore(() => ({ token: { token: 'test-token' } }))
      const gated = renderToStaticMarkup(
        React.createElement(Provider, { store },
          React.createElement(StaticRouter, { location: path },
            React.createElement(LegalConsentGate, null, React.createElement('span', null, 'Recuperación disponible'))))
      )
      assert.match(gated, /Recuperación disponible/)
      assert.equal(resolveSeo(path, 'https://example.test').robots, 'noindex, nofollow')
    }
  } finally {
    if (previousLocation === undefined) delete globalThis.location
    else globalThis.location = previousLocation
    await server.close()
  }
})
