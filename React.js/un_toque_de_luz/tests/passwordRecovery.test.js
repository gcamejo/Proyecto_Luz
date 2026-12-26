import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { completePasswordReset, requestPasswordResetCode } from '../src/api/passwordRecovery.js'

test('password recovery endpoints send their expected payloads', async () => {
  const requests = []
  const api = {
    post: async (url, payload) => {
      requests.push({ url, payload })
      return { data: { message: 'ok' } }
    },
  }

  await requestPasswordResetCode(api, 'ana@example.test')
  await completePasswordReset(api, {
    email: 'ana@example.test',
    code: '123456',
    password: 'new-secure-password',
    password_confirmation: 'new-secure-password',
  })

  assert.deepEqual(requests, [
    { url: 'api/password/reset-code', payload: { email: 'ana@example.test' } },
    {
      url: 'api/password/reset',
      payload: {
        email: 'ana@example.test',
        code: '123456',
        password: 'new-secure-password',
        password_confirmation: 'new-secure-password',
      },
    },
  ])
})

test('password recovery page is reachable publicly from login', () => {
  const app = readFileSync(new URL('../src/pages/App.jsx', import.meta.url), 'utf8')
  const login = readFileSync(new URL('../src/pages/Login.jsx', import.meta.url), 'utf8')
  const gate = readFileSync(new URL('../src/components/LegalConsentGate.jsx', import.meta.url), 'utf8')

  assert.match(app, /path="\/recuperar-contrasena" element={<PasswordRecovery\/>}/)
  assert.match(login, /to="\/recuperar-contrasena">¿Olvidaste tu contraseña\?<\/Link>/)
  assert.match(gate, /publicRecoveryPaths = \[[^\]]*'\/recuperar-contrasena'/)
})
