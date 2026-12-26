import React, { useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/axios'
import { completePasswordReset, requestPasswordResetCode } from '../api/passwordRecovery'

const PasswordRecovery = () => {
  const [email, setEmail] = useState('')
  const [code, setCode] = useState('')
  const [password, setPassword] = useState('')
  const [passwordConfirmation, setPasswordConfirmation] = useState('')
  const [step, setStep] = useState('email')
  const [message, setMessage] = useState('')
  const [error, setError] = useState('')
  const [submitting, setSubmitting] = useState(false)
  const [completed, setCompleted] = useState(false)

  const handleRequestCode = async event => {
    event.preventDefault()
    if (submitting) return

    setSubmitting(true)
    setMessage('')
    setError('')
    try {
      const response = await requestPasswordResetCode(api, email.trim())
      setStep('code')
      setMessage(response.data?.message || 'Si el correo corresponde a una cuenta, recibirás un código para continuar.')
    } catch (requestError) {
      setError(requestError.response?.status === 429
        ? 'Se solicitaron demasiados códigos. Esperá un momento antes de volver a intentar.'
        : requestError.response?.data?.message || 'No pudimos procesar la solicitud. Intentá nuevamente.')
    } finally {
      setSubmitting(false)
    }
  }

  const handleComplete = async event => {
    event.preventDefault()
    if (submitting) return

    if (!/^\d{6}$/.test(code)) {
      setError('Ingresá el código de 6 números que recibiste.')
      return
    }
    if (password.length < 8 || password.length > 100) {
      setError('La contraseña debe tener entre 8 y 100 caracteres.')
      return
    }
    if (password !== passwordConfirmation) {
      setError('Las contraseñas no coinciden.')
      return
    }

    setSubmitting(true)
    setMessage('')
    setError('')
    try {
      const response = await completePasswordReset(api, {
        email: email.trim(),
        code,
        password,
        password_confirmation: passwordConfirmation,
      })
      setMessage(response.data?.message || 'La contraseña se actualizó. Ya podés iniciar sesión.')
      setCompleted(true)
    } catch (requestError) {
      setError(requestError.response?.status === 429
        ? 'Se realizaron demasiados intentos. Esperá un momento y solicitá un código nuevo.'
        : requestError.response?.data?.message || 'No pudimos cambiar la contraseña. Revisá el código e intentá nuevamente.')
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
            <p className='login-kicker'>Acceso a tu cuenta</p>
            <h1>Recuperar contraseña</h1>
          </div>
        </div>

        <form className='form-login-int' onSubmit={step === 'email' ? handleRequestCode : handleComplete}>
          <p>Te enviaremos un código al correo registrado para que puedas elegir una contraseña nueva.</p>

          {step === 'email' ? (
            <>
              <label htmlFor='recovery-email' className='form-label'>Correo electrónico</label>
              <input
                id='recovery-email'
                className='form-control'
                type='email'
                autoComplete='email'
                maxLength='254'
                required
                value={email}
                onChange={event => setEmail(event.target.value)}
                disabled={submitting}
              />
              <button className='login-submit' type='submit' disabled={submitting}>
                {submitting ? 'Enviando…' : 'Enviar código'}
              </button>
            </>
          ) : !completed ? (
            <>
              <label htmlFor='recovery-code' className='form-label'>Código de 6 números</label>
              <input
                id='recovery-code'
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

              <label htmlFor='recovery-password' className='form-label'>Nueva contraseña</label>
              <input
                id='recovery-password'
                className='form-control'
                type='password'
                autoComplete='new-password'
                minLength='8'
                maxLength='100'
                required
                value={password}
                onChange={event => setPassword(event.target.value)}
                disabled={submitting}
              />

              <label htmlFor='recovery-password-confirmation' className='form-label'>Confirmar contraseña</label>
              <input
                id='recovery-password-confirmation'
                className='form-control'
                type='password'
                autoComplete='new-password'
                minLength='8'
                maxLength='100'
                required
                value={passwordConfirmation}
                onChange={event => setPasswordConfirmation(event.target.value)}
                disabled={submitting}
              />

              <button className='login-submit' type='submit' disabled={submitting}>
                {submitting ? 'Actualizando…' : 'Cambiar contraseña'}
              </button>
              <button className='recovery-back' type='button' onClick={() => {
                setStep('email')
                setCode('')
                setError('')
              }} disabled={submitting}>
                Usar otro correo
              </button>
            </>
          ) : (
            <Link className='login-submit recovery-login-link' to='/login'>Volver a iniciar sesión</Link>
          )}

          {message && <p className='recovery-message' role='status'>{message}</p>}
          {error && <p className='login-message' role='alert'>{error}</p>}
          {!completed && <p className='login-register'><Link to='/login'>Volver a iniciar sesión</Link></p>}
        </form>
      </div>
    </section>
  )
}

export default PasswordRecovery
