import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'
import { requestEmailVerificationCode, verifyEmailCode } from '../src/api/emailVerification.js'

test('email verification API helpers send the expected routes and payloads', async () => {
  const calls = []
  const api = {
    post: async (path, payload) => {
      calls.push({ path, payload })
      return { data: { message: 'ok' } }
    },
  }

  await requestEmailVerificationCode(api, 'person@example.test')
  await verifyEmailCode(api, { email: 'person@example.test', code: '123456' })

  assert.deepEqual(calls, [
    { path: 'api/email/verification-code', payload: { email: 'person@example.test' } },
    { path: 'api/email/verify', payload: { email: 'person@example.test', code: '123456' } },
  ])
})

test('verification page is public and linked from signup and blocked login', async () => {
  const [app, gate, signup, login] = await Promise.all([
    readFile(new URL('../src/pages/App.jsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/components/LegalConsentGate.jsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/pages/FichaCreate.jsx', import.meta.url), 'utf8'),
    readFile(new URL('../src/pages/Login.jsx', import.meta.url), 'utf8'),
  ])

  assert.match(app, /path="\/verificar-email"\s+element={<EmailVerification\/>}/)
  assert.match(gate, /'\/verificar-email'/)
  assert.match(signup, /navigate\(isAdminCreate \? '\/verFichas' : '\/verificar-email'/)
  assert.match(login, /to='\/verificar-email'/)
})
