import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { actividadesDeReservas, crearReserva, datosEncuentro, decisionesPagosEliminacion, descripcionEncuentro, encuentroVacio, errorSolicitud, filtrarReservasPorActividad } from '../src/api/actividadReservas.js'

const source = path => readFileSync(new URL(`../src/${path}`, import.meta.url), 'utf8')

test('eliminar actividad exige una decisión explícita para cada pago', () => {
  const pagos = [{ id: 1 }, { id: 2 }]
  assert.throws(() => decisionesPagosEliminacion(pagos, { 1: false }), /cada pago/)
  assert.throws(() => decisionesPagosEliminacion(pagos, { 1: false, 2: 'false' }), /cada pago/)
  assert.deepEqual(decisionesPagosEliminacion(pagos, { 1: false, 2: true }), [
    { id: 1, eliminar: false }, { id: 2, eliminar: true },
  ])
  assert.deepEqual(decisionesPagosEliminacion([], {}), [])
})

test('encuentro opcional se envía con los campos y tipos del contrato', () => {
  assert.deepEqual(datosEncuentro({ ...encuentroVacio, fecha: '2027-01-21', hora_inicio: '18:30', cupo: '12', precio: '5000.50', sena: '1000' }), {
    fecha: '2027-01-21', hora_inicio: '18:30', cupo: 12, precio: 5000.5, sena: 1000,
  })
  const create = source('pages/ActividadesCreate.jsx')
  assert.match(create, /reservable \? \{ \.\.\.values, encuentro: datosEncuentro\(encuentro\) \} : values/)
  const admin = source('components/EncuentrosAdmin.jsx')
  assert.match(admin, /api\/admin\/actividades\/\$\{actividadId\}\/encuentros/)
  assert.match(admin, /axios\.post\(url, datosEncuentro\(values\)\)/)
})

test('reserva pública envía consentimiento y conserva errores de la API', async () => {
  let request
  const api = { post: async (...args) => { request = args; return { data: { id: 8 } } } }
  await crearReserva(api, 42, 'ana@example.com', '123456')
  assert.deepEqual(request, ['api/actividad-encuentros/42/reservas', { email: 'ana@example.com', telefono: '123456', acepta_privacidad: true }])
  const failure = { response: { data: { errors: { email: ['Correo inválido'], encuentro: ['Sin cupo'] } } } }
  assert.equal(errorSolicitud(failure), 'Correo inválido Sin cupo')
  assert.match(errorSolicitud({ isAxiosError: true, message: 'Network Error' }), /No se pudo conectar/)
  await assert.rejects(crearReserva({ post: async () => { throw failure } }, 42, 'a', '1'), error => error === failure)
})

test('detalle presenta fecha, hora, precio, seña y cupos', () => {
  assert.equal(descripcionEncuentro({ fecha: '2027-01-21', hora_inicio: '18:30:00', precio: '5000.00', sena: '1000.00', disponibles: 3 }), '2027-01-21 18:30 · Precio: $5000.00 · Seña: $1000.00 · Disponibles: 3')
})

test('interfaz conserva WhatsApp y Yoga, requiere privacidad y no descarta el formulario al fallar', () => {
  const card = source('components/CardActividades.jsx')
  assert.match(card, /usesCycleBooking \? <Link[\s\S]*to='\/comenzar-yoga'/)
  assert.match(card, /<WhatsAppLink[\s\S]*label='Solicitar turno'/)
  assert.match(card, /!edit && encuentros\.length > 0/)
  const booking = source('components/ReservaActividad.jsx')
  assert.match(booking, /type='checkbox' required checked=\{acepta\}/)
  assert.match(booking, /to='\/privacidad'/)
  assert.match(booking, /disabled=\{Number\(item\.disponibles\) <= 0\}/)
  assert.match(booking, /catch \(requestError\) \{\s*setError\(errorSolicitud\(requestError\)\)/)
  assert.match(source('pages/Actividades.jsx'), /pendiente de seña\. No se realizó ningún pago/)
})

test('tabla administrativa restringida al perfil y actualizaciones confirmadas', () => {
  const app = source('pages/App.jsx')
  assert.match(app, /usuarioLogueado\?\.perfil === 'Admin' && <Route path="\/adminActividades"/)
  assert.match(source('pages/Actividades.jsx'), /\{admin && <ReservasActividadesAdmin \/>\}/)
  const admin = source('components/ReservasActividadesAdmin.jsx')
  assert.match(admin, /api\/admin\/actividad-reservas/)
  assert.match(admin, /window\.confirm/)
  assert.match(admin, /axios\.patch\(`api\/admin\/actividad-reservas\/\$\{reserva\.id\}`, \{ estado \}\)/)
  assert.match(admin, /await mutate\(\)/)
})

test('filtro de actividad usa el id, distingue títulos iguales y conserva todas las reservas por defecto', () => {
  const reservas = [
    { id: 1, encuentro: { actividad: { id: 1, titulo: 'Taller' } } },
    { id: 2, encuentro: { actividad: { id: 2, titulo: 'Taller' } } },
    { id: 3, encuentro: { actividad: { id: 1, titulo: 'Taller' } } },
    { id: 4, encuentro: null },
  ]
  assert.deepEqual(actividadesDeReservas(reservas).map(actividad => actividad.id), [1, 2])
  assert.deepEqual(filtrarReservasPorActividad(reservas, ''), reservas)
  assert.deepEqual(filtrarReservasPorActividad(reservas, '1').map(reserva => reserva.id), [1, 3])
  assert.deepEqual(filtrarReservasPorActividad(reservas, '2').map(reserva => reserva.id), [2])
  assert.deepEqual(filtrarReservasPorActividad(reservas, '3'), [])
  const admin = source('components/ReservasActividadesAdmin.jsx')
  assert.match(admin, /htmlFor='reservas-filtro-actividad'/)
  assert.match(admin, /reservasFiltradas\.map/)
  assert.match(admin, /reserva\.estado === 'pendiente_sena' && <button[^\r\n]*>Confirmar/)
})

test('horarios se presenta como opcional al crear y editar, también con encuentros', () => {
  for (const page of ['pages/ActividadesCreate.jsx', 'pages/ActividadesEdit.jsx']) {
    const form = source(page)
    assert.match(form, /<label htmlFor='horarios'>Horarios \(opcional\)<\/label>/)
    assert.doesNotMatch(form, /<label htmlFor='horarios'>Horarios \*<\/label>/)
  }
  assert.match(source('pages/ActividadesCreate.jsx'), /reservable && <EncuentroFields/)
})
