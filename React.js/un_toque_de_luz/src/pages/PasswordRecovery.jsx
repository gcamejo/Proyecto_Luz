import React, { useRef, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import api from '../api/axios'
import { safeInternalRedirect } from '../utils/safeInternalRedirect'

const PasswordRecovery = ({ mode }) => {
  const location = useLocation()
  const navigate = useNavigate()
  const params = new URLSearchParams(location.search)
  const token = params.get('token')
  const resetEmail = params.get('email')
  const isReset = mode === 'reset'
  const redirect = safeInternalRedirect(params.get('redirect'))
  const loginPath = redirect === '/' ? '/login' : `/login?redirect=${encodeURIComponent(redirect)}`
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [status, setStatus] = useState({ type: '', message: '' })
  const [submitting, setSubmitting] = useState(false)
  const submittingRef = useRef(false)
  const invalidLink = isReset && (!token || !resetEmail) && status.type !== 'success'

  const submit = async event => {
    event.preventDefault()
    if (submittingRef.current || invalidLink) return
    setStatus({ type: '', message: '' })
    if (isReset && password !== confirmation) {
      setStatus({ type: 'error', message: 'Las contraseñas no coinciden.' })
      return
    }

    submittingRef.current = true
    setSubmitting(true)
    try {
      if (isReset) {
        await api.post('api/password/reset', { email: resetEmail, token, password, password_confirmation: confirmation })
        setPassword('')
        setConfirmation('')
        setStatus({ type: 'success', message: 'Tu contraseña fue actualizada. Ya podés iniciar sesión.' })
        navigate('/recuperar-contrasena', { replace: true })
      } else {
        await api.post('api/password/forgot', { email: email.trim() })
        setStatus({ type: 'success', message: 'Si el correo está registrado, intentaremos enviar un enlace. Si no llega, intentá nuevamente más tarde.' })
      }
    } catch (error) {
      const code = error.response?.status
      const errors = error.response?.data?.errors
      const message = code === 429
        ? 'Realizaste demasiados intentos. Esperá un momento antes de volver a intentar.'
        : isReset && code === 422 && (errors?.token || errors?.email)
          ? 'El enlace no es válido o venció. Solicitá uno nuevo.'
          : isReset && code === 422 && errors?.password
            ? 'Revisá que la contraseña tenga entre 8 y 100 caracteres y que ambas coincidan.'
            : error.response?.data?.message || 'No pudimos completar la solicitud. Verificá tu conexión e intentá nuevamente.'
      setStatus({ type: 'error', message })
    } finally {
      submittingRef.current = false
      setSubmitting(false)
    }
  }

  return (
    <section className='login-page'>
      <form className='form-login' onSubmit={submit}>
        <div className='tituloLogin'>
          <img src='/imagenes-sitio/compartidas/logo_principal.jpg' alt='' width='56' height='56' />
          <div>
            <p className='login-kicker'>Un espacio para vos</p>
            <h1>{isReset ? 'Crear nueva contraseña' : 'Recuperar contraseña'}</h1>
          </div>
        </div>
        <div className='form-login-int'>
          {invalidLink ? (
            <p className='login-message' role='alert'>El enlace está incompleto. Solicitá uno nuevo.</p>
          ) : status.type !== 'success' && (
            <>
              <p className='login-recovery-intro'>{isReset ? 'Elegí una contraseña nueva para tu cuenta.' : 'Ingresá tu correo para solicitar un enlace de recuperación.'}</p>
              {isReset ? (
                <>
                  <label htmlFor='recovery-password' className='form-label'>Nueva contraseña</label>
                  <input id='recovery-password' className='form-control' type='password' autoComplete='new-password' value={password} onChange={event => setPassword(event.target.value)} minLength='8' maxLength='100' required disabled={submitting} />
                  <label htmlFor='recovery-confirmation' className='form-label'>Confirmar contraseña</label>
                  <input id='recovery-confirmation' className='form-control' type='password' autoComplete='new-password' value={confirmation} onChange={event => setConfirmation(event.target.value)} minLength='8' maxLength='100' required disabled={submitting} />
                </>
              ) : (
                <>
                  <label htmlFor='recovery-email' className='form-label'>Correo electrónico</label>
                  <input id='recovery-email' className='form-control' type='email' autoComplete='email' value={email} onChange={event => setEmail(event.target.value)} maxLength='100' required disabled={submitting} />
                </>
              )}
            </>
          )}
          {status.message && <p className={`login-message${status.type === 'success' ? ' login-message-success' : ''}`} role={status.type === 'error' ? 'alert' : 'status'}>{status.message}</p>}
          {!invalidLink && status.type !== 'success' && <button className='login-submit' type='submit' disabled={submitting}>{submitting ? 'Enviando...' : isReset ? 'Guardar contraseña' : 'Enviar enlace'}</button>}
          {(invalidLink || (isReset && status.type === 'error')) && <p className='login-register'><Link to='/olvide-contrasena'>Solicitar otro enlace</Link></p>}
          <p className='login-register'><Link to={loginPath}>Volver a iniciar sesión</Link></p>
        </div>
      </form>
    </section>
  )
}

export default PasswordRecovery
