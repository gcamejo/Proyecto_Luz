import React, { useEffect, useState } from 'react'
import CardActividades from '../components/CardActividades'
import ReservasActividadesAdmin from '../components/ReservasActividadesAdmin'

import '../Styles/Actividades.css'

import { useDispatch, useSelector } from 'react-redux'
import { getActividades } from '../store/Slice/actividades/actividades'
import { Link } from 'react-router-dom'
import { useSWRConfig } from 'swr'
import { BsFlower1, BsPlusCircleFill } from 'react-icons/bs'



const Actividades = ({admin}) => {
  
  const dispatch = useDispatch()
  const { mutate } = useSWRConfig()
  const [refreshError, setRefreshError] = useState('')
  const [reservationNotice, setReservationNotice] = useState('')
  const refreshAfterDelete = async () => {
    try {
      await Promise.all([
        mutate('api/admin/actividad-reservas'),
        mutate(key => typeof key === 'string' && key.startsWith('api/payments/admin/standalone-payments?')),
      ])
      setRefreshError('')
    } catch {
      setRefreshError('La actividad se eliminó, pero no se pudieron actualizar las reservas o los pagos. Recargá la página.')
    }
  }
  const refreshAfterReservation = async titulo => {
    setReservationNotice(`Reserva para ${titulo} registrada, pendiente de seña. No se realizó ningún pago.`)
    try {
      await dispatch(getActividades({ silent: true }))
      setRefreshError('')
    } catch {
      setRefreshError('La reserva se registró, pero no se pudo actualizar la disponibilidad. Recargá la página.')
    }
  }
    
  const {actividades, isLoading, error} = useSelector((estado => estado.actividades))
  
  useEffect(() => {
    dispatch(getActividades())
  },[dispatch])

  
  return (
    <>
    <section className='actividades-page'>
        <header className={`actividades-header${admin ? '' : ' actividades-header-public'}`}>
          <div>
            <p className='actividades-eyebrow'>{admin ? 'Un toque de luz' : 'Un espacio para conectar con vos'}</p>
            <h1>Terapias Holísticas</h1>
            <p className='actividades-intro'>Descubrí nuestras propuestas y regalate un momento de bienestar.</p>
          </div>
          {!admin && <BsFlower1 className='actividades-header-icon' aria-hidden='true' />}
          {admin && <Link className='actividades-create' to='/nuevaActividad'>
            <BsPlusCircleFill aria-hidden='true' />
            <span>Nueva actividad</span>
          </Link>}
        </header>

        {reservationNotice && <p className='actividades-empty' role='status'>{reservationNotice}</p>}
        {refreshError && <p className='actividades-empty' role='alert'>{refreshError}</p>}
        {isLoading ? (
          <div className='actividades-loading' role='status' aria-live='polite'>
            <div className='actividades-loading-label'>
              <span className='actividades-loading-indicator' aria-hidden='true' />
              <span>Cargando terapias holísticas...</span>
            </div>
            <div className='actividades-grid actividades-loading-grid' aria-hidden='true'>
              {Array.from({length: 3}, (_, index) => (
                <article className='actividades-loading-card' key={index}>
                  <div className='actividades-skeleton actividades-skeleton-image' />
                  <div className='actividades-loading-content'>
                    <div className='actividades-skeleton actividades-skeleton-title' />
                    <div className='actividades-skeleton actividades-skeleton-line' />
                    <div className='actividades-skeleton actividades-skeleton-line actividades-skeleton-line-short' />
                    <div className='actividades-skeleton actividades-skeleton-schedule' />
                  </div>
                </article>
              ))}
            </div>
          </div>
        ) : error ? <p className='actividades-empty' role='alert'>{error}</p> : actividades.length > 0 ? <div className='actividades-grid'>
          {actividades.map(actividad => (
            <CardActividades
              key={actividad.id}
              id={actividad.id}
              name={actividad.urlImagen}
              tit={actividad.titulo}
              des={actividad.descripcion}
              hor={actividad.horarios}
              edit={admin}
              encuentros={actividad.encuentros || []}
              onReserved={refreshAfterReservation}
              onDeleted={refreshAfterDelete}
            />
          ))}
        </div> : <p className='actividades-empty'>Próximamente vas a encontrar nuevas terapias holísticas.</p>}
        {admin && <ReservasActividadesAdmin />}
    </section>
    
   </>
  )
}

export default Actividades