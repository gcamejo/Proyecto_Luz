import React, { useState } from 'react'
import { BsPencilSquare, BsTrash, BsWhatsapp } from 'react-icons/bs'
import { Link } from 'react-router-dom'
import { deleteActividad } from '../store/Slice/actividades/actividades'
import axios, { apiAssetUrl } from '../api/axios'
import { formatMoney } from '../utils/money'
import { decisionesPagosEliminacion } from '../api/actividadReservas'
import WhatsAppLink from './WhatsAppLink'
import ReservaActividad from './ReservaActividad'

import '../Styles/Actividades.css'

import { useDispatch } from 'react-redux'



const CardActividades = ({id, name, tit, des, hor, edit, encuentros = [], onReserved, onDeleted}) => {

const dispatch = useDispatch()
const [confirmingDelete, setConfirmingDelete] = useState(false)
const [deleting, setDeleting] = useState(false)
const [deleteError, setDeleteError] = useState(null)
const [deleteImpact, setDeleteImpact] = useState(null)
const [paymentChoices, setPaymentChoices] = useState({})
const [loadingImpact, setLoadingImpact] = useState(false)

const urlImagen = apiAssetUrl(`storage/img/${encodeURIComponent(name)}`)
const usesCycleBooking = /yoga/i.test(tit || '')

const prepararEliminacion = async () => {
  setDeleteError(null)
  setDeleteImpact(null)
  setPaymentChoices({})
  setConfirmingDelete(true)
  setLoadingImpact(true)
  try {
    const { data } = await axios.get(`api/admin/actividades/${id}/delete-impact`, { timeout: 10000 })
    setDeleteImpact(data)
  } catch (error) {
    setDeleteError(error.response?.data?.message || error.message || 'No se pudo consultar la actividad.')
  } finally {
    setLoadingImpact(false)
  }
}

const borrarActividad = async (e) =>{
  e.preventDefault()
  if (deleting || !deleteImpact || deleteImpact.reservas_activas > 0) return
  setDeleting(true)
  setDeleteError(null)
  try {
    const pagos = decisionesPagosEliminacion(deleteImpact.pagos, paymentChoices)
    await dispatch(deleteActividad(id, pagos))
    onDeleted?.()
  } catch (error) {
    setDeleteError(error.response?.data?.message || error.message || 'No se pudo eliminar la actividad.')
    setDeleting(false)
  }
}

  return (
    <>
      <article className='actividades-card'>
        <img className='actividades-image' src={urlImagen} alt={`Imagen de la actividad ${tit}`} loading='lazy' decoding='async' />
        <div className='actividades-card-content'>
          <h2 className='actividades-card-title'>{tit}</h2>
          <p className='actividades-description'>{des}</p>
          <div className='actividades-schedule'>
            <span>Horarios</span>
            <p>{hor}</p>
          </div>
          <div className='actividades-actions'>
            {edit ? <>
              <Link className='actividades-action actividades-action-edit' to={`/editarActividad/${id}`}>
                <BsPencilSquare aria-hidden='true' />
                <span>Editar</span>
              </Link>
              <button className='actividades-action actividades-action-delete' type='button' onClick={prepararEliminacion} aria-label={`Eliminar actividad ${tit}`}>
                <BsTrash aria-hidden='true' />
                <span>Eliminar</span>
              </button>
            </> : usesCycleBooking ? <Link className='actividades-action actividades-action-book' to='/comenzar-yoga'>
              <span>Ver clases mensuales de Yoga</span>
            </Link> : <WhatsAppLink
              className='actividades-action actividades-action-book'
              activityName={tit}
              label='Solicitar turno'
              ariaLabel={`Solicitar turno por WhatsApp para ${tit}`}
            />}
          </div>
          {!edit && encuentros.length > 0 && <ReservaActividad id={id} titulo={tit} encuentros={encuentros} onReserved={onReserved} />}
        </div>
      </article>
      {confirmingDelete && <div className='actividad-delete-overlay'>
        <section className='actividad-delete-dialog' role='dialog' aria-modal='true' aria-labelledby={`actividad-${id}-delete-title`} aria-describedby={`actividad-${id}-delete-description`}>
          <h2 id={`actividad-${id}-delete-title`}>Eliminar actividad</h2>
          <div className='actividad-delete-details'>
            {name && <img src={urlImagen} alt={`Imagen de la actividad ${tit}`} />}
            <div>
              <h3>{tit}</h3>
              <p id={`actividad-${id}-delete-description`}>{des}</p>
              <p><strong>Horarios:</strong> {hor}</p>
            </div>
          </div>
          <p className='actividad-delete-status'>Se eliminarán definitivamente la actividad, sus encuentros y sus reservas canceladas. Esta acción no se puede deshacer.</p>
          {loadingImpact && <p className='actividad-delete-status' role='status'>Consultando reservas y pagos...</p>}
          {deleteImpact?.reservas_activas > 0 && <p className='actividad-delete-error' role='alert'>Hay {deleteImpact.reservas_activas} reserva(s) activa(s). Cancelalas antes de eliminar la actividad.</p>}
          {deleteImpact?.pagos?.length > 0 && <div className='actividad-delete-payments'>
            <p>Elegí qué hacer con cada pago vinculado. Los pagos conservados mantendrán datos históricos de la actividad y la reserva, incluidos correo y teléfono.</p>
            {deleteImpact.pagos.map(pago => <fieldset key={pago.id}>
              <legend>Pago #{pago.id} · {pago.nombre} · {formatMoney(pago.monto)} · {pago.fecha_pago} · {pago.estado}</legend>
              {pago.referencia && <span>Referencia: {pago.referencia}</span>}
              {pago.reserva && <span>Reserva #{pago.reserva.id}: {pago.reserva.email}</span>}
              <label><input type='radio' name={`pago-${id}-${pago.id}`} checked={paymentChoices[pago.id] === false} onChange={() => setPaymentChoices(current => ({ ...current, [pago.id]: false }))} /> Conservar pago</label>
              <label><input type='radio' name={`pago-${id}-${pago.id}`} checked={paymentChoices[pago.id] === true} onChange={() => setPaymentChoices(current => ({ ...current, [pago.id]: true }))} /> Eliminar pago definitivamente</label>
            </fieldset>)}
          </div>}
          {deleteError && <p className='actividad-delete-error' role='alert'>{deleteError}</p>}
          {deleting && <p className='actividad-delete-status' role='status'>Eliminando actividad...</p>}
          <div className='actividad-delete-actions'>
            <button type='button' className='actividad-form-cancel' onClick={() => setConfirmingDelete(false)} disabled={deleting || loadingImpact} autoFocus>Cancelar</button>
            <button type='button' className='actividad-delete-confirm' onClick={borrarActividad} disabled={deleting || loadingImpact || !deleteImpact || deleteImpact.reservas_activas > 0}>
              {deleting ? 'Eliminando...' : 'Confirmar eliminación'}
            </button>
          </div>
        </section>
      </div>}
      
    </>
  )
}

export default CardActividades