import React, { useState } from 'react'
import { Link } from 'react-router-dom'
import axios from '../api/axios'
import { crearReserva, descripcionEncuentro, errorSolicitud } from '../api/actividadReservas'

export default function ReservaActividad({ id, titulo, encuentros, onReserved }) {
  const [open, setOpen] = useState(false)
  const [encuentro, setEncuentro] = useState('')
  const [email, setEmail] = useState('')
  const [telefono, setTelefono] = useState('')
  const [acepta, setAcepta] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const selected = encuentros.find(item => String(item.id) === encuentro)

  const submit = async event => {
    event.preventDefault()
    if (saving || !acepta) return
    setSaving(true)
    setError('')
    try {
      await crearReserva(axios, encuentro, email, telefono)
      setOpen(false)
      await onReserved(titulo)
    } catch (requestError) {
      setError(errorSolicitud(requestError))
    } finally {
      setSaving(false)
    }
  }

  return <div className='reserva-actividad'>
    <button className='actividades-action actividades-action-book' type='button' onClick={() => { setOpen(!open); setError('') }} aria-expanded={open} aria-controls={`reserva-${id}`}>Reservar</button>
    {open && <form id={`reserva-${id}`} onSubmit={submit}>
      <h3>Reservar {titulo}</h3>
      <div className='actividad-form-field'>
        <label htmlFor={`encuentro-${id}`}>Encuentro</label>
        <select id={`encuentro-${id}`} value={encuentro} onChange={e => setEncuentro(e.target.value)} required>
          <option value=''>Seleccioná un encuentro</option>
          {encuentros.map(item => <option key={item.id} value={item.id} disabled={Number(item.disponibles) <= 0}>{descripcionEncuentro(item)}</option>)}
        </select>
      </div>
      {selected && <p>{descripcionEncuentro(selected)}</p>}
      <div className='actividad-form-field'><label htmlFor={`email-${id}`}>Correo</label><input id={`email-${id}`} type='email' required value={email} onChange={e => setEmail(e.target.value)} /></div>
      <div className='actividad-form-field'><label htmlFor={`telefono-${id}`}>Teléfono</label><input id={`telefono-${id}`} type='tel' required value={telefono} onChange={e => setTelefono(e.target.value)} /></div>
      <label><input type='checkbox' required checked={acepta} onChange={e => setAcepta(e.target.checked)} /> Acepto la <Link to='/privacidad' target='_blank' rel='noopener noreferrer'>política de privacidad</Link>.</label>
      {error && <p className='actividad-form-error' role='alert'>{error}</p>}
      <button className='actividad-form-submit' type='submit' disabled={saving}>{saving ? 'Reservando...' : 'Confirmar reserva'}</button>
    </form>}
  </div>
}
