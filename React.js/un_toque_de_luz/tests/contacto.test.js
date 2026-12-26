import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { submitContact, validateContactPayload } from '../src/api/contact.js'

test('contact route, footer link, public gate and SEO are wired', () => {
  const app = readFileSync(new URL('../src/pages/App.jsx', import.meta.url), 'utf8')
  const footer = readFileSync(new URL('../src/components/Footer.jsx', import.meta.url), 'utf8')
  const gate = readFileSync(new URL('../src/components/LegalConsentGate.jsx', import.meta.url), 'utf8')
  const seo = readFileSync(new URL('../src/content/seoContent.js', import.meta.url), 'utf8')

  assert.match(app, /path="\/contacto" element={<Contacto\/>}/)
  assert.match(footer, /to='\/contacto'>Formulario de contacto/)
  assert.match(gate, /\/contacto/)
  assert.match(seo, /'\/contacto'/)
  assert.match(readFileSync(new URL('../public/sitemap.xml', import.meta.url), 'utf8'), /\/contacto/)
})

test('contact frontend validates required fields and allowed rubros', () => {
  assert.deepEqual(validateContactPayload({
    nombre: 'Ana',
    correo: 'ana@example.com',
    rubro: 'Yoga',
    mensaje: 'Quiero consultar por una clase.',
    acepta_privacidad: true,
  }), {})

  const errors = validateContactPayload({
    nombre: '',
    correo: 'correo-malo',
    rubro: 'Otro',
    mensaje: 'corto',
    acepta_privacidad: false,
  })
  assert.ok(errors.nombre)
  assert.ok(errors.correo)
  assert.ok(errors.rubro)
  assert.ok(errors.mensaje)
  assert.ok(errors.acepta_privacidad)

  assert.ok(validateContactPayload({
    nombre: 'Ana\nReply-To: attacker@example.com',
    correo: 'ana@example.com',
    rubro: 'Yoga',
    mensaje: 'Quiero consultar por una clase.',
    acepta_privacidad: true,
  }).nombre)
})

test('contact submit reports success and API errors without losing WhatsApp', async () => {
  let sent
  const api = {
    post: async (url, payload, options) => {
      sent = { url, payload, options }
      return { data: { message: 'Tu consulta fue recibida correctamente.' } }
    },
  }
  const success = await submitContact(api, {
    nombre: 'Ana',
    correo: 'ana@example.com',
    rubro: 'Yoga',
    mensaje: 'Quiero consultar por una clase.',
    acepta_privacidad: true,
  })
  assert.equal(success.data.message, 'Tu consulta fue recibida correctamente.')
  assert.equal(sent.url, 'api/public/contact')
  assert.equal(sent.options, undefined)

  const footer = readFileSync(new URL('../src/components/Footer.jsx', import.meta.url), 'utf8')
  assert.match(footer, /VITE_WHATSAPP_NUMBER/)
  assert.match(footer, /WhatsApp/)

  const failingApi = {
    post: async () => {
      const error = new Error('Request failed')
      error.response = { status: 503, data: { message: 'No pudimos enviar tu consulta por una falla del servicio.' } }
      throw error
    },
  }
  await assert.rejects(
    submitContact(failingApi, {}),
    error => error.response?.status === 503 && /falla del servicio/.test(error.response.data.message),
  )
})
