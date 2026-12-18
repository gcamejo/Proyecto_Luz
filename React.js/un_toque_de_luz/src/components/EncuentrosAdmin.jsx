import React, { useState } from 'react'
import useSWR from 'swr'
import axios from '../api/axios'
import fetcher from '../api/fetcher'
import { datosEncuentro, descripcionEncuentro, encuentroVacio, errorSolicitud } from '../api/actividadReservas'
import EncuentroFields from './EncuentroFields'

export default function EncuentrosAdmin({ actividadId }) {
  const [values, setValues] = useState(encuentroVacio)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const url = `api/admin/actividades/${actividadId}/encuentros`
  const { data, error: loadError, isLoading, mutate } = useSWR(url, fetcher)

  const submit = async event => {
    event.preventDefault()
    if (saving) return
    setSaving(true)
    setError('')
    setNotice('')
    try {
      await axios.post(url, datosEncuentro(values))
      setValues(encuentroVacio)
      setNotice('Encuentro creado.')
      try { await mutate() } catch { setNotice('Encuentro creado, pero no se pudo actualizar la lista. Recargá la página.') }
    } catch (requestError) {
      setError(errorSolicitud(requestError))
    } finally {
      setSaving(false)
    }
  }

  return <section className='actividad-admin-section' aria-labelledby='encuentros-admin-title'>
    <h2 id='encuentros-admin-title'>Encuentros</h2>
    {isLoading && <p role='status'>Cargando encuentros...</p>}
    {loadError && <p role='alert'>No se pudieron cargar los encuentros: {errorSolicitud(loadError)}</p>}
    {!loadError && data && (data.length ? <ul>{data.map(item => <li key={item.id}>{descripcionEncuentro(item)} · Estado: {item.estado} · Cupo: {item.cupo}</li>)}</ul> : <p>No hay encuentros.</p>)}
    <form onSubmit={submit}>
      <h3>Crear encuentro</h3>
      <EncuentroFields prefix='nuevo-encuentro' values={values} onChange={e => setValues({ ...values, [e.target.name]: e.target.value })} />
      {error && <p className='actividad-form-error' role='alert'>{error}</p>}
      {notice && <p role='status'>{notice}</p>}
      <button className='actividad-form-submit' type='submit' disabled={saving}>{saving ? 'Guardando...' : 'Crear encuentro'}</button>
    </form>
  </section>
}
