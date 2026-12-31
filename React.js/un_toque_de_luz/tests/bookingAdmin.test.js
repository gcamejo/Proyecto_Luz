import assert from 'node:assert/strict'
import test from 'node:test'
import React from 'react'
import { renderToStaticMarkup } from 'react-dom/server'
import { createServer } from 'vite'

test('generated classes show their cycle type and name, including archived cycles', async () => {
  const server = await createServer({ configFile: false, envFile: false, server: { middlewareMode: true, hmr: false }, appType: 'custom' })
  try {
    server.config.env.VITE_API_URL = 'https://example.test/'
    const { default: BookingAdmin } = await server.ssrLoadModule('/src/pages/BookingAdmin.jsx')
    const { SWRConfig, unstable_serialize } = await server.ssrLoadModule('swr')
    const cycle = { id: 1, nombre: 'Mañana', tipo: 'yoga', fecha_inicio: '2026-10-01', fecha_fin: '2026-10-31', clases_por_semana: 1, precio: '10000', clases_count: 1, horarios: [{ id: 1, dia_semana: 1, hora_inicio: '10:00:00', pivot: { hora_inicio: '11:30:00' } }] }
    const classItem = { id: 1, fecha: '2026-10-15', hora_inicio: '10:00:00', duracion_min: 60, cupo: 5, ocupados: 0, estado: 'programada', reservas: [] }
    const classes = [
      { ...classItem, ciclo: { nombre: cycle.nombre, tipo: cycle.tipo } },
      { ...classItem, id: 2, ciclo: { nombre: 'Ciclo archivado', tipo: 'balance_fitboard' } },
      { ...classItem, id: 3, fecha: '2020-01-10', ciclo: { nombre: 'Ciclo de otro mes', tipo: 'yoga' } },
    ]
    const fallback = {
      'api/booking/admin/schedules': [],
      'api/booking/admin/cycles': [cycle],
      'api/booking/admin/holidays': [],
      [unstable_serialize(['api/booking/admin/classes', {}])]: classes,
    }
    const html = renderToStaticMarkup(
      React.createElement(SWRConfig, { value: { revalidateOnMount: false, fallback } }, React.createElement(BookingAdmin))
    )
    assert.match(html, /Yoga · Mañana · 60 min/)
    assert.match(html, /Balance Fitboard · Ciclo archivado · 60 min/)
    assert.match(html, /<option value="1">Yoga · Mañana<\/option>/)
    assert.match(html, /<option value="2020-01">/)
    assert.doesNotMatch(html, /Ciclo de otro mes/)
    assert.match(html, /Lunes 11:30/)
    assert.match(html, /<button[^>]*>Cambiar horario<\/button>/)
    assert.match(html, /<button[^>]*>Ampliar período<\/button>/)
  } finally {
    await server.close()
  }
})
