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
    const render = cycles => renderToStaticMarkup(
      React.createElement(SWRConfig, { value: { revalidateOnMount: false, fallback: { 'api/booking/cycles/active': cycles } } },
        React.createElement(StaticRouter, { location: '/reservarCiclo?ciclo_id=1' }, React.createElement(BookingStudent)))
    )

    const html = render([cycle])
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
  } finally {
    await server.close()
  }
})
