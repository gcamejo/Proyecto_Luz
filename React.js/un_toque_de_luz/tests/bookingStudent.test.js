import assert from 'node:assert/strict'
import test from 'node:test'
import React from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { StaticRouter } from 'react-router-dom/server.js'
import { createServer } from 'vite'

test('cycle and individual bookings appear in separate sections with their own prices', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: BookingStudent } = await server.ssrLoadModule('/src/pages/BookingStudent.jsx')
    const { SWRConfig } = await server.ssrLoadModule('swr')
    const cycle = {
      id: 1,
      nombre: 'Yoga octubre',
      tipo: 'yoga',
      fecha_inicio: '2026-10-01',
      fecha_fin: '2026-10-31',
      clases_por_semana: 1,
      precio: '10000.00',
      precio_clase_individual: '2500.00',
      clases: [{
        id: 7,
        horario_id: 3,
        fecha: '2026-10-08',
        hora_inicio: '10:00:00',
        duracion_min: 60,
        nivel: 'General',
        disponibles: 2,
        reservada_por_usuario: 0,
        horario: { id: 3, dia_semana: 4, hora_inicio: '10:00:00', duracion_min: 60 },
      }],
    }
    const render = (cycles, location = '/reservarCiclo?ciclo_id=1') => renderToStaticMarkup(
      React.createElement(SWRConfig, { value: { revalidateOnMount: false, fallback: { 'api/booking/cycles/active': cycles } } },
        React.createElement(StaticRouter, { location }, React.createElement(BookingStudent)))
    )

    const html = render([cycle])
    assert.match(html, /href="#booking-cycles-title">Elegir un ciclo/)
    assert.match(html, /href="#booking-individual-title">Elegir clases individuales/)
    const cyclesSection = html.match(/<section class="booking-offer-section" aria-labelledby="booking-cycles-title">([\s\S]*?)<\/section>/)?.[1]
    const individualSection = html.match(/<section class="booking-offer-section" aria-labelledby="booking-individual-title">([\s\S]*?)<\/section>/)?.[1]
    assert.ok(cyclesSection, html)
    assert.ok(individualSection, html)
    assert.match(cyclesSection, /Ciclos/)
    assert.match(cyclesSection, /class="booking-price">\$10\.000/)
    assert.match(cyclesSection, /Inscribirme al ciclo/)
    assert.doesNotMatch(cyclesSection, /Reservar esta clase/)
    assert.match(individualSection, /Clases individuales/)
    assert.match(individualSection, /class="booking-price">\$2\.500/)
    assert.match(individualSection, /Reservar esta clase/)
    assert.doesNotMatch(individualSection, /Inscribirme al ciclo/)

    const unpriced = render([{ ...cycle, precio_clase_individual: null }])
    assert.match(unpriced, /Precio no disponible/)
    assert.match(unpriced, /<button[^>]*disabled=""[^>]*>Reservar esta clase<\/button>/)
    const balance = { ...cycle, id: 2, nombre: 'Balance prueba', tipo: 'balance_fitboard' }
    const other = { ...cycle, id: 3, nombre: 'Otra práctica', tipo: 'otros' }
    const yoga = render([cycle, balance, other], '/reservarCiclo')
    assert.match(yoga, /Yoga octubre/)
    assert.doesNotMatch(yoga, /Balance prueba|Otra práctica/)
    const preselected = render([cycle, balance], '/reservarCiclo?ciclo_id=2')
    assert.match(preselected, /Yoga octubre/)
    assert.doesNotMatch(preselected, /Balance prueba/)
    const filtered = render([cycle, balance], '/reservarCiclo?tipo=balance_fitboard')
    assert.match(filtered, /Balance prueba/)
    assert.doesNotMatch(filtered, /Yoga octubre/)
    assert.match(render([cycle], '/reservarCiclo?tipo=balance_fitboard'), /No hay ciclos abiertos/)
    assert.match(render([cycle, other], '/reservarCiclo?tipo=otros'), /Otra práctica/)
    assert.doesNotMatch(render([cycle, balance], '/reservarCiclo?tipo='), /Yoga octubre|Balance prueba/)
    assert.match(render([cycle, balance], '/reservarCiclo?tipo='), /La categoría solicitada no es válida/)
  } finally {
    await server.close()
  }
})
