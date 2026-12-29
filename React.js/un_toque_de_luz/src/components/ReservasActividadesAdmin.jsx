import React, { useEffect, useState } from 'react'
import useSWR from 'swr'
import axios from '../api/axios'
import fetcher from '../api/fetcher'
import { actividadesDeReservas, errorSolicitud, filtrarReservasPorActividad } from '../api/actividadReservas'

export default function ReservasActividadesAdmin() {
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [actividadId, setActividadId] = useState('')
  const { data, error: loadError, isLoading, mutate } = useSWR('api/admin/actividad-reservas', fetcher)
  const actividades = actividadesDeReservas(data || [])
  const reservasFiltradas = filtrarReservasPorActividad(data || [], actividadId)

  useEffect(() => {
    if (data && actividadId && !data.some(reserva => String(reserva.encuentro?.actividad?.id) === actividadId)) {
      setActividadId('')
    }
  }, [data, actividadId])

  const changeState = async (reserva, estado) => {
    if (saving || !window.confirm(`¿${estado === 'confirmada' ? 'Confirmar' : 'Cancelar'} la reserva de ${reserva.email}?`)) return
    setSaving(true)
    setError('')
    setNotice('')
    try {
      await axios.patch(`api/admin/actividad-reservas/${reserva.id}`, { estado })
      setNotice('Reserva actualizada.')
      try { await mutate() } catch { setNotice('Reserva actualizada, pero no se pudo actualizar la lista. Recargá la página.') }
    } catch (requestError) {
      setError(errorSolicitud(requestError))
    } finally {
      setSaving(false)
    }
  }

  return <section className='actividad-admin-section actividad-reservas-admin' aria-labelledby='reservas-actividades-title'>
    <h2 id='reservas-actividades-title'>Reservas de terapias holísticas</h2>
    {error && <p className='actividad-form-error' role='alert'>{error}</p>}
    {notice && <p role='status'>{notice}</p>}
    {isLoading && <p role='status'>Cargando reservas...</p>}
    {loadError && <p role='alert'>No se pudieron cargar las reservas: {errorSolicitud(loadError)}</p>}
    {!loadError && data && data.length > 0 && <div className='actividad-form-field'>
      <label htmlFor='reservas-filtro-actividad'>Filtrar por actividad</label>
      <select id='reservas-filtro-actividad' value={actividadId} onChange={event => setActividadId(event.target.value)}>
        <option value=''>Todas las terapias holísticas</option>
        {actividades.map(actividad => <option key={actividad.id} value={String(actividad.id)}>{actividad.titulo || 'Actividad'} (#{actividad.id})</option>)}
      </select>
    </div>}
    {!loadError && data && (reservasFiltradas.length ? <div className='actividad-table-scroll'><table>
      <thead><tr><th>Actividad</th><th>Encuentro</th><th>Correo</th><th>Teléfono</th><th>Precio</th><th>Seña</th><th>Estado</th><th>Acciones</th></tr></thead>
      <tbody>{reservasFiltradas.map(reserva => <tr key={reserva.id}>
        <td>{reserva.encuentro?.actividad?.titulo}</td>
        <td>{reserva.encuentro?.fecha?.slice(0, 10)} {reserva.encuentro?.hora_inicio?.slice(0, 5)}</td>
        <td>{reserva.email}</td><td>{reserva.telefono}</td><td>${reserva.precio}</td><td>${reserva.sena}</td><td>{reserva.estado}</td>
        <td><div className='actividad-table-actions'>
          {reserva.estado === 'pendiente_sena' && <button type='button' className='actividad-form-cancel' disabled={saving} onClick={() => changeState(reserva, 'confirmada')}>Confirmar</button>}
          {reserva.estado !== 'cancelada' && <button type='button' className='actividad-form-cancel' disabled={saving} onClick={() => changeState(reserva, 'cancelada')}>Cancelar</button>}
        </div></td>
      </tr>)}</tbody>
    </table></div> : <p>{data.length ? 'No hay reservas para esta actividad.' : 'No hay reservas de terapias holísticas.'}</p>)}
  </section>
}
