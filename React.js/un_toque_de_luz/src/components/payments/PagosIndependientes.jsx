import React, { useState } from 'react'
import useSWR from 'swr'
import axios from '../../api/axios'
import fetcher from '../../api/fetcher'
import { formatMoney, toCents } from '../../utils/money'
import ActionModal from './ActionModal'
import { METODOS, StatusBadge, formatDate, formatPeriod, requestError, todayBuenosAires } from './shared'

const metodoOptions = Object.entries(METODOS).map(([value, label]) => ({ value, label }))
const endpoint = 'api/payments/admin/standalone-payments'

const PaymentForm = ({ onSubmit, onClose }) => {
  const [tipo, setTipo] = useState('libre')
  const [concepto, setConcepto] = useState('')
  const [actividadId, setActividadId] = useState('')
  const [reservaId, setReservaId] = useState('')
  const { data: actividades, error: actividadesError } = useSWR(tipo === 'actividad' ? 'api/actividades' : null, fetcher)
  const { data: reservas, error: reservasError } = useSWR(
    tipo === 'actividad' && actividadId ? `api/admin/actividad-reservas?actividad_id=${encodeURIComponent(actividadId)}` : null,
    fetcher
  )

  const fields = [
    { name: 'nombre', label: 'Nombre de la persona', type: 'text', required: true },
    { name: 'monto', label: 'Monto', type: 'money', required: true },
    { name: 'fecha_pago', label: 'Fecha de pago', type: 'date', required: true, defaultValue: todayBuenosAires(), max: todayBuenosAires() },
    { name: 'metodo', label: 'Método', type: 'select', options: metodoOptions, defaultValue: 'efectivo' },
    { name: 'referencia', label: 'Referencia (opcional)', type: 'text' },
    { name: 'nota', label: 'Nota (opcional)', type: 'textarea', maxLength: 500 },
  ]

  return <ActionModal
    title='Registrar pago individual'
    message='El pago no modifica la cuenta de un alumno ni confirma automáticamente ninguna reserva.'
    fields={fields}
    submitLabel='Registrar pago'
    onClose={onClose}
    onSubmit={values => {
      const cents = toCents(values.monto)
      if (!/^\d{1,10}([.,]\d{1,2})?$/.test(values.monto.trim()) || cents === null || cents <= 0) throw new Error('Ingresá un monto positivo de hasta diez cifras y dos decimales.')
      if (tipo === 'libre' && !concepto.trim()) throw new Error('Completá el concepto.')
      if (tipo === 'actividad' && !actividadId) throw new Error('Elegí una actividad.')
      return onSubmit({
        nombre: values.nombre.trim(),
        monto: values.monto.trim().replace(',', '.'),
        fecha_pago: values.fecha_pago,
        metodo: values.metodo,
        referencia: values.referencia.trim() || null,
        nota: values.nota.trim() || null,
        ...(tipo === 'actividad'
          ? { actividad_id: Number(actividadId), reserva_id: reservaId ? Number(reservaId) : null }
          : { concepto: concepto.trim() }),
      })
    }}
    renderExtra={() => <>
      <div className='payment-field'>
        <label>Tipo de pago
          <select value={tipo} onChange={event => { setTipo(event.target.value); setActividadId(''); setReservaId('') }}>
            <option value='libre'>Libre</option>
            <option value='actividad'>Actividad</option>
          </select>
        </label>
      </div>
      {tipo === 'libre' ? <div className='payment-field'>
        <label>Concepto<input value={concepto} onChange={event => setConcepto(event.target.value)} maxLength={255} /></label>
      </div> : <>
        <div className='payment-field'>
          <label>Actividad
            <select value={actividadId} onChange={event => { setActividadId(event.target.value); setReservaId('') }} disabled={!actividades}>
              <option value=''>{actividades ? 'Elegí una actividad' : 'Cargando terapias holísticas...'}</option>
              {(actividades || []).map(actividad => <option key={actividad.id} value={actividad.id}>{actividad.titulo || `Actividad #${actividad.id}`}</option>)}
            </select>
          </label>
          {actividadesError && <p role='alert'>No se pudieron cargar las terapias holísticas: {requestError(actividadesError)}</p>}
        </div>
        {actividadId && <div className='payment-field'>
          <label>Reserva vinculada (opcional)
            <select value={reservaId} onChange={event => setReservaId(event.target.value)} disabled={!reservas}>
              <option value=''>{reservas ? 'Sin vincular' : 'Cargando reservas...'}</option>
              {(reservas || []).map(reserva => <option key={reserva.id} value={reserva.id}>
                #{reserva.id} · {reserva.email} · {reserva.encuentro?.fecha?.slice(0, 10)} {reserva.encuentro?.hora_inicio?.slice(0, 5)} · {reserva.estado}
              </option>)}
            </select>
          </label>
          {reservasError && <p role='alert'>No se pudieron cargar las reservas: {requestError(reservasError)}</p>}
        </div>}
      </>}
    </>}
  />
}

export default function PagosIndependientes({ periodo }) {
  const [dialog, setDialog] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const { data: pagos, error: loadError, isLoading, mutate } = useSWR(`${endpoint}?periodo=${encodeURIComponent(periodo)}`, fetcher)

  const save = async (request, message) => {
    await request()
    setError('')
    setNotice(message)
    try {
      await mutate()
    } catch (refreshError) {
      setError(`El cambio se guardó, pero no se pudo actualizar la lista: ${requestError(refreshError)}`)
    }
  }

  return <section className='booking-section' aria-labelledby='pagos-independientes-title'>
    <div className='booking-section-heading'>
      <h2 id='pagos-independientes-title'>Pagos individuales de {formatPeriod(periodo)}</h2>
      <button type='button' className='booking-button booking-button-primary' onClick={() => setDialog({ type: 'create' })}>Registrar pago individual</button>
    </div>
    <p className='booking-muted'>Estos pagos se registran por separado de las cuentas de alumnos. La seña se confirma manualmente en reservas.</p>
    {error && <p className='booking-message booking-message-error' role='alert'>{error}</p>}
    {notice && <p className='booking-message booking-message-success' role='status'>{notice}</p>}
    {isLoading && <p className='booking-message' role='status'>Cargando pagos individuales...</p>}
    {loadError && <p className='booking-message booking-message-error' role='alert'>No se pudieron cargar los pagos: {requestError(loadError)}</p>}
    {!loadError && pagos && (pagos.length === 0 ? <p className='booking-empty'>No hay pagos individuales en este mes.</p> : <>
      <p><strong>Total vigente: {formatMoney(pagos.filter(pago => pago.estado === 'vigente').reduce((total, pago) => total + toCents(pago.monto), 0))}</strong></p>
      <div className='payment-table-wrap'><table className='payment-table'>
        <thead><tr><th>Fecha</th><th>Persona</th><th>Actividad o concepto</th><th>Reserva</th><th className='payment-amount'>Monto</th><th>Método</th><th>Nota</th><th>Estado</th><th>Acciones</th></tr></thead>
        <tbody>{pagos.map(pago => <tr key={pago.id}>
          <td>{formatDate(pago.fecha_pago)}</td>
          <td>{pago.nombre}</td>
          <td>
            {pago.actividad?.titulo || pago.concepto}
            {(pago.historial_eliminacion || []).map((historial, index) => <div key={index}>{historial.actividad?.titulo || historial.concepto} (actividad eliminada)</div>)}
          </td>
          <td>
            {pago.reserva && `#${pago.reserva.id} · ${pago.reserva.email} · ${pago.reserva.encuentro?.fecha || ''} ${pago.reserva.encuentro?.hora_inicio || ''}`}
            {(pago.historial_eliminacion || []).filter(historial => historial.reserva).map((historial, index) => <div key={index}>
              #{historial.reserva.id} · {historial.reserva.email} · {historial.reserva.encuentro?.fecha || ''} {historial.reserva.encuentro?.hora_inicio || ''} (reserva eliminada)
            </div>)}
            {!pago.reserva && !(pago.historial_eliminacion || []).some(historial => historial.reserva) && 'Sin vincular'}
          </td>
          <td className='payment-amount'>{formatMoney(pago.monto)}</td>
          <td>{METODOS[pago.metodo] || pago.metodo}{pago.referencia && <small className='booking-muted'> ({pago.referencia})</small>}</td>
          <td>{pago.nota || '—'}</td>
          <td><StatusBadge estado={pago.estado} />{pago.motivo_anulacion && <small className='booking-muted'> Motivo: {pago.motivo_anulacion}</small>}</td>
          <td>{pago.estado === 'vigente' && <button type='button' className='booking-text-button booking-text-button-danger' onClick={() => setDialog({ type: 'void', pago })}>Anular pago</button>}</td>
        </tr>)}</tbody>
      </table></div></>)}
    {dialog?.type === 'create' && <PaymentForm onClose={() => setDialog(null)} onSubmit={payload => save(() => axios.post(endpoint, payload), 'Pago individual registrado.')} />}
    {dialog?.type === 'void' && <ActionModal
      title='Anular pago individual'
      message={`Pago de ${formatMoney(dialog.pago.monto)} de ${dialog.pago.nombre}. La reserva vinculada no cambiará de estado.`}
      fields={[{ name: 'motivo', label: 'Motivo', type: 'textarea', required: true, maxLength: 500 }]}
      submitLabel='Anular pago'
      danger
      onClose={() => setDialog(null)}
      onSubmit={values => save(() => axios.patch(`${endpoint}/${dialog.pago.id}/void`, { motivo: values.motivo.trim() }), 'Pago individual anulado.')}
    />}
  </section>
}
