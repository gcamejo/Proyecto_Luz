import React, { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/axios'
import { submitContact, validateContactPayload } from '../api/contact'
import '../Styles/Contacto.css'

const initialValues = {
  nombre: '',
  correo: '',
  rubro: '',
  mensaje: '',
  acepta_privacidad: false,
  company_website: '',
}

const Contacto = () => {
  const [values, setValues] = useState(initialValues)
  const [errors, setErrors] = useState({})
  const [status, setStatus] = useState({ type: '', message: '' })
  const [submitting, setSubmitting] = useState(false)
  const submittingRef = useRef(false)

  const update = event => {
    const { name, type, value, checked } = event.target
    setValues(current => ({ ...current, [name]: type === 'checkbox' ? checked : value }))
    if (errors[name]) setErrors(current => ({ ...current, [name]: undefined }))
  }

  const onSubmit = async event => {
    event.preventDefault()
    if (submittingRef.current) return

    const nextErrors = validateContactPayload(values)
    setErrors(nextErrors)
    setStatus({ type: '', message: '' })
    if (Object.keys(nextErrors).length) {
      setStatus({ type: 'error', message: 'Revisá los campos marcados antes de enviar.' })
      return
    }

    submittingRef.current = true
    setSubmitting(true)
    try {
      const response = await submitContact(api, values)
      setStatus({ type: 'success', message: response.data?.message || 'Tu consulta fue recibida correctamente.' })
      setValues(initialValues)
    } catch (requestError) {
      const data = requestError.response?.data
      const message = requestError.response?.status === 429
        ? 'Enviaste demasiadas consultas. Esperá un momento antes de volver a intentar.'
        : data?.message || 'No pudimos confirmar el envío. Verificá tu conexión antes de volver a intentar.'
      setStatus({ type: 'error', message })
    } finally {
      submittingRef.current = false
      setSubmitting(false)
    }
  }

  return (
    <section className='contact-page' aria-labelledby='contact-title'>
      <div className='contact-intro'>
        <p className='contact-kicker'>Consultas</p>
        <h1 id='contact-title'>Escribinos</h1>
        <p>Contanos qué necesitás y elegí el rubro para que podamos orientar tu consulta.</p>
      </div>

      <form className='contact-form' onSubmit={onSubmit} noValidate>
        {status.message && (
          <div className={`contact-status contact-status-${status.type}`} role={status.type === 'error' ? 'alert' : 'status'}>
            {status.message}
          </div>
        )}

        <div className='contact-honeypot' aria-hidden='true'>
          <label htmlFor='contact-company-website'>Dejá este campo vacío</label>
          <input
            id='contact-company-website'
            name='company_website'
            value={values.company_website}
            onChange={update}
            tabIndex={-1}
            autoComplete='off'
          />
        </div>

        <div className='contact-field'>
          <label htmlFor='contact-nombre'>Nombre</label>
          <input id='contact-nombre' name='nombre' value={values.nombre} onChange={update} required maxLength='100' autoComplete='name' aria-invalid={Boolean(errors.nombre)} aria-describedby={errors.nombre ? 'contact-nombre-error' : undefined} />
          {errors.nombre && <p id='contact-nombre-error' className='contact-field-error'>{errors.nombre}</p>}
        </div>

        <div className='contact-field'>
          <label htmlFor='contact-correo'>Correo electrónico</label>
          <input id='contact-correo' name='correo' type='email' value={values.correo} onChange={update} required maxLength='254' autoComplete='email' aria-invalid={Boolean(errors.correo)} aria-describedby={errors.correo ? 'contact-correo-error' : undefined} />
          {errors.correo && <p id='contact-correo-error' className='contact-field-error'>{errors.correo}</p>}
        </div>

        <fieldset className='contact-field' aria-describedby={errors.rubro ? 'contact-rubro-error' : undefined}>
          <legend>Rubro</legend>
          <div className='contact-rubros'>
            {['Yoga', 'Muebles LED'].map(rubro => (
              <label key={rubro}>
                <input type='radio' name='rubro' value={rubro} checked={values.rubro === rubro} onChange={update} required aria-invalid={Boolean(errors.rubro)} />
                <span>{rubro}</span>
              </label>
            ))}
          </div>
          {errors.rubro && <p id='contact-rubro-error' className='contact-field-error'>{errors.rubro}</p>}
        </fieldset>

        <div className='contact-field'>
          <label htmlFor='contact-mensaje'>Mensaje</label>
          <textarea id='contact-mensaje' name='mensaje' value={values.mensaje} onChange={update} required maxLength='3000' rows='7' aria-invalid={Boolean(errors.mensaje)} aria-describedby={errors.mensaje ? 'contact-mensaje-error' : 'contact-mensaje-help'} />
          <p id='contact-mensaje-help' className='contact-field-help'>{values.mensaje.length}/3000 caracteres</p>
          {errors.mensaje && <p id='contact-mensaje-error' className='contact-field-error'>{errors.mensaje}</p>}
        </div>

        <div className='contact-consent'>
          <label>
            <input
              type='checkbox'
              name='acepta_privacidad'
              checked={values.acepta_privacidad}
              onChange={update}
              required
              aria-invalid={Boolean(errors.acepta_privacidad)}
              aria-describedby={errors.acepta_privacidad ? 'contact-privacy-error' : undefined}
            />
            <span>Leí y acepto la <Link to='/privacidad'>Política de Privacidad</Link>.</span>
          </label>
          {errors.acepta_privacidad && <p id='contact-privacy-error' className='contact-field-error'>{errors.acepta_privacidad}</p>}
        </div>
        <button type='submit' className='contact-submit' disabled={submitting}>
          {submitting ? 'Enviando…' : 'Enviar consulta'}
        </button>
      </form>
    </section>
  )
}

export default Contacto
