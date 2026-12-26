import React, { useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import api from '../api/axios'
import { requestEmailVerificationCode, verifyEmailCode } from '../api/emailVerification'

const EmailVerification = () => {
  const location = useLocation()
  const [email, setEmail] = useState(location.state?.email || '')
  const [code, setCode] = useState('')
  const [step, setStep] = useState(location.state?.codeSent ? 'code' : 'email')
  const [message, setMessage] = useState(location.state?.codeSent
    ? 'Si el correo está disponible, recibirás un código de verificación. Revisá también el correo no deseado.'
    : '')
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [verified, setVerified] = useState(false)

  const handleRequestCode = async event => {
    event.preventDefault()
    if (submitting) return

    setSubmitting(true)
    setMessage('')
    setError('')
    try {
      const response = await requestEmailVerificationCode(api, email.trim())
      setStep('code')
      setMessage(response.data?.message || 'Si la cuenta existe y aún no está verificada, recibirás un código.')
    } catch (requestError) {
      setError(requestError.response?.status === 429
        ? 'Se solicitaron demasiados códigos. Esperá un momento antes de volver a intentar.'
        : requestError.response?.data?.message || 'No pudimos procesar la solicitud. Intentá nuevamente.')
    } finally {
      setSubmitting(false)
    }
  }

  const handleVerify = async event => {
    event.preventDefault()
    if (submitting) return

    setSubmitting(true)
    setMessage('')
    setError('')
    try {
      const response = await verifyEmailCode(api, { email: email.trim(), code })
      setMessage(response.data?.message || 'Correo verificado. Ya podés iniciar sesión.')
      setVerified(true)
    } catch (requestError) {
      setError(requestError.response?.status === 429
        ? 'Se realizaron demasiados intentos. Esperá un momento antes de volver a intentar.'
        : requestError.response?.data?.message || 'No pudimos verificar el correo. Revisá el código e intentá nuevamente.')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <section className='login-page'>
      <div className='form-login'>
        <div className='tituloLogin'>
          <img src='/imagenes-sitio/compartidas/logo_principal.jpg' alt='Un Toque de Luz' width='56' height='56' />
          <div>
            <p className='login-kicker'>Activación de cuenta</p>
            <h1>Verificar correo</h1>
          </div>
        </div>

        <form className='form-login-int' onSubmit={step === 'email' ? handleRequestCode : handleVerify}>
          <p>Verificá tu correo para habilitar el inicio de sesión.</p>
          {step === 'email' || !verified ? (
            <>
              <label htmlFor='verification-email' className='form-label'>Correo electrónico</label>
              <input
                id='verification-email'
                className='form-control'
                type='email'
                autoComplete='email'
                maxLength='100'
                required
                value={email}
                onChange={event => setEmail(event.target.value)}
                disabled={submitting || (step === 'code' && !verified)}
              />
              {step === 'email' ? (
                <button className='login-submit' type='submit' disabled={submitting}>
                  {submitting ? 'Enviando…' : 'Enviar código'}
                </button>
              ) : (
                <>
                  <label htmlFor='verification-code' className='form-label'>Código de 6 números</label>
                  <input
                    id='verification-code'
                    className='form-control'
                    type='text'
                    inputMode='numeric'
                    autoComplete='one-time-code'
                    pattern='[0-9]{6}'
                    maxLength='6'
                    required
                    value={code}
                    onChange={event => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
                    disabled={submitting}
                  />
                  <button className='login-submit' type='submit' disabled={submitting}>
                    {submitting ? 'Verificando…' : 'Verificar correo'}
                  </button>
                  <button className='recovery-back' type='button' onClick={handleRequestCode} disabled={submitting}>
                    Reenviar código
                  </button>
                  <button className='recovery-back' type='button' onClick={() => {
                    setStep('email')
                    setCode('')
                    setError('')
                  }} disabled={submitting}>
                    Usar otro correo
                  </button>
                </>
              )}
            </>
          ) : (
            <Link
              className='login-submit recovery-login-link'
              to='/login'
              state={{ email, verified: true, redirect: location.state?.redirect }}
            >
              Iniciar sesión
            </Link>
          )}

          {message && <p className='recovery-message' role='status'>{message}</p>}
          {error && <p className='login-message' role='alert'>{error}</p>}
          {!verified && <p className='login-register'><Link to='/login'>Volver a iniciar sesión</Link></p>}
        </form>
      </div>
    </section>
  )
}

export default EmailVerification
