import assert from 'node:assert/strict'
import test from 'node:test'
import React from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { Provider } from 'react-redux'
import { createStore } from 'redux'
import { StaticRouter } from 'react-router-dom/server.js'
import { createServer } from 'vite'

test('Balance displays generated classes and sends users to the filtered booking flow', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: BalanceFitboard } = await server.ssrLoadModule('/src/pages/BalanceFitboard.jsx')
    const { SWRConfig } = await server.ssrLoadModule('swr')
    const cycle = {
      id: 8, nombre: 'Balance tarde', descripcion: 'Grupo inicial', precio: '10000.00',
      precio_clase_individual: '2500.00', hay_lugares: true,
      fecha_inicio: '2099-12-01', fecha_fin: '2099-12-31', clases_por_semana: 1,
      clases: [{ id: 15, fecha: '2099-12-30', hora_inicio: '18:30', duracion_min: 60, disponibles: 3 }],
      horarios: [{ dia: 'miércoles', hora_inicio: '18:30', duracion_min: 60, hay_lugares: true }],
    }
    const render = (token, cycles = [cycle]) => renderToStaticMarkup(
      React.createElement(Provider, { store: createStore(() => ({ token: { token } })) },
        React.createElement(SWRConfig, { value: { revalidateOnMount: false, fallback: { 'api/public/balance-fitboard/cycles': { cycles } } } },
          React.createElement(StaticRouter, { location: '/balance-fitboard' }, React.createElement(BalanceFitboard))))
    )
    const html = render('token')
    assert.match(html, /Balance tarde/)
    assert.match(html, /Grupo inicial/)
    assert.match(html, /miércoles[^0-9]*18:30/)
    assert.match(html, /\$ 10\.000,00/)
    assert.match(html, /Clase individual<\/dt><dd>\$ 2\.500,00/)
    assert.match(html, /href="\/reservarCiclo\?ciclo_id=8&amp;tipo=balance_fitboard"/)
    assert.match(render(null), /redirect=%2FreservarCiclo%3Fciclo_id%3D8%26tipo%3Dbalance_fitboard/)
    assert.match(render('token', []), /Todavía no hay clases disponibles/)
  } finally {
    await server.close()
  }
})
