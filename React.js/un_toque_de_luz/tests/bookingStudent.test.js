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
    assert.match(html, /href="#booking-cycles-title">Elegir clases mensuales/)
    assert.match(html, /href="#booking-individual-title">Elegir clases individuales/)
    const cyclesSection = html.match(/<section class="booking-offer-section" aria-labelledby="booking-cycles-title">([\s\S]*?)<\/section>/)?.[1]
    const individualSection = html.match(/<section class="booking-offer-section" aria-labelledby="booking-individual-title">([\s\S]*?)<\/section>/)?.[1]
    assert.ok(cyclesSection, html)
    assert.ok(individualSection, html)
    assert.match(cyclesSection, /Clases mensuales/)
    assert.match(cyclesSection, /Cuota mensual<\/span><p class="booking-price">\$10\.000/)
    assert.match(cyclesSection, /Inscribirme por mes/)
    assert.doesNotMatch(cyclesSection, /Reservar esta clase/)
    assert.match(individualSection, /Clases individuales/)
    assert.match(individualSection, /class="booking-price">\$2\.500/)
    assert.match(individualSection, /Reservar esta clase/)
    assert.doesNotMatch(individualSection, /Inscribirme por mes/)

    const twoMonths = render([{ ...cycle, clases: [...cycle.clases, { ...cycle.clases[0], id: 8, fecha: '2026-11-05' }] }])
    assert.match(twoMonths, /aria-pressed="true">Octubre[^<]*2026<\/button>/)
    assert.match(twoMonths, /aria-pressed="false">Noviembre[^<]*2026<\/button>/)
    assert.equal(twoMonths.match(/>Reservar esta clase<\/button>/g).length, 1)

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
    assert.match(render([cycle], '/reservarCiclo?tipo=balance_fitboard'), /No hay clases mensuales abiertas/)
    assert.match(render([cycle, other], '/reservarCiclo?tipo=otros'), /Otra práctica/)
    assert.doesNotMatch(render([cycle, balance], '/reservarCiclo?tipo='), /Yoga octubre|Balance prueba/)
    assert.match(render([cycle, balance], '/reservarCiclo?tipo='), /La categoría solicitada no es válida/)
  } finally {
    await server.close()
  }
})

test('my bookings displays extension months and blocks recovery when payment is missing', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: MyBookings } = await server.ssrLoadModule('/src/pages/MyBookings.jsx')
    const { SWRConfig } = await server.ssrLoadModule('swr')
    const fallback = {
      'api/booking/me': { inscripciones: [{
        id: 1, ciclo_id: 1, tipo: 'ciclo', estado: 'activa', reservas: [],
        ciclo: { nombre: 'Yoga', fecha_inicio: '2026-10-01', fecha_fin: '2026-11-30' },
        meses_extension_disponibles: [{ periodo: '2026-11', clases: 4, precio: '1000.00', motivo_bloqueo: null }],
      }] },
      'api/booking/credits': [{ id: 4, estado: 'disponible', vence_en: '2026-10-31', motivo_bloqueo_pago: 'Pago del mes pendiente.' }],
      'api/booking/recoveries/available-classes': [],
    }
    const html = renderToStaticMarkup(
      React.createElement(SWRConfig, { value: { revalidateOnMount: false, fallback } },
        React.createElement(StaticRouter, { location: '/misReservas' }, React.createElement(MyBookings)))
    )
    assert.match(html, /noviembre 2026 · 4 clases · cuota a generar \$1\.000/)
    assert.match(html, />Inscribirme al mes<\/button>/)
    assert.match(html, /Pago del mes pendiente\./)
    assert.match(html, /<select[^>]*id="credit-class-4"[^>]*disabled=""/)
    assert.match(html, /<button[^>]*disabled=""[^>]*>[\s\S]*?Usar crédito<\/button>/)
  } finally {
    await server.close()
  }
})
