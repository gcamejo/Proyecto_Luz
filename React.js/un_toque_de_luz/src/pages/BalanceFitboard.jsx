import React from 'react'
import { Link } from 'react-router-dom'
import { useSelector } from 'react-redux'
import useSWR from 'swr'
import fetcher from '../api/fetcher'
import WhatsAppLink from '../components/WhatsAppLink'
import { cycleRegistrationFlow } from '../utils/cycleRegistrationFlow'
import { formatMoney } from '../utils/money'
import '../Styles/BalanceFitboard.css'

const bookingPath = '/reservarCiclo?tipo=balance_fitboard'
const registerPath = `/cargarFicha?redirect=${encodeURIComponent(bookingPath)}&volver=${encodeURIComponent('/balance-fitboard')}`
const dateFormatter = new Intl.DateTimeFormat('es-AR', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })
const formatDate = date => dateFormatter.format(new Date(`${date}T12:00:00Z`))

const BalanceFitboard = () => {
  const { token } = useSelector(state => state.token)
  const { data, error, isLoading } = useSWR('api/public/balance-fitboard/cycles', fetcher)
  const cycles = data?.cycles || []
  const actionTarget = token ? bookingPath : registerPath

  return <div className='balance-page'>
    <section className='balance-hero' aria-labelledby='balance-title'>
      <div className='balance-hero-copy'>
        <p className='balance-eyebrow'>Un toque de Luz / Movimiento</p>
        <h1 id='balance-title'>Balance<br /><span>Fitboard</span></h1>
        <p className='balance-intro'>Un espacio para encontrarte con el movimiento y el equilibrio, a tu ritmo.</p>
        <div className='balance-actions'>
          <a className='balance-button balance-button-dark' href='#clases-balance'>Ver clases disponibles <span aria-hidden='true'>↗</span></a>
          <WhatsAppLink className='balance-button balance-button-outline' activityName='Balance Fitboard' message='Hola, quisiera consultar por las clases de Balance Fitboard.' label='Consultar por WhatsApp' ariaLabel='Consultar por WhatsApp sobre Balance Fitboard' />
        </div>
      </div>
      <div className='balance-hero-art'>
        <img src='/imagenes-sitio/balance-fitboard/logo_balance.jpg' alt='' />
        <span>Movimiento / Equilibrio</span>
      </div>
    </section>

    <section id='clases-balance' className='balance-classes' aria-labelledby='balance-classes-title'>
      <header className='balance-section-heading'>
        <div><p className='balance-eyebrow'>01 / Encontrá tu espacio</p><h2 id='balance-classes-title'>Clases disponibles</h2></div>
        <p>Elegí clases mensuales o reservá una clase individual. Las clases publicadas corresponden a Balance Fitboard.</p>
      </header>
      {isLoading && <p className='balance-message' role='status'>Cargando clases...</p>}
      {error && <p className='balance-message balance-error' role='alert'>No se pudieron cargar las clases. Intentá nuevamente más tarde.</p>}
      {!isLoading && !error && cycles.length === 0 && <p className='balance-message'>Todavía no hay clases disponibles. Volvé a consultar pronto.</p>}
      <div className='balance-cycle-list'>
        {cycles.map(cycle => {
          const flow = cycleRegistrationFlow(cycle.id, { tipo: 'balance_fitboard', returnPath: '/balance-fitboard' })
          return <article className='balance-cycle' key={cycle.id}>
            <header><div><p className='balance-eyebrow'>Clases mensuales / Balance Fitboard</p><h3>{cycle.nombre}</h3></div><span className='balance-availability'>{cycle.hay_lugares ? 'Con lugares' : 'Sin lugares'}</span></header>
            {cycle.descripcion && <p>{cycle.descripcion}</p>}
            <div className='balance-prices'>
              <span>Cuota mensual: <strong>{formatMoney(cycle.precio)}</strong>{cycle.proxima_cuota && ` · desde ${cycle.proxima_cuota.desde.split('-').reverse().join('/')}: ${formatMoney(cycle.proxima_cuota.precio)}`}</span>
              <span>Clase individual: <strong>{cycle.precio_clase_individual == null ? 'Sin configurar' : formatMoney(cycle.precio_clase_individual)}</strong></span>
            </div>
            <ul className='balance-class-list' aria-label={`Clases de ${cycle.nombre}`}>
              {cycle.clases.map(clase => <li key={clase.id}>
                <span><strong>{formatDate(clase.fecha)}</strong> · {clase.hora_inicio} · {clase.duracion_min} min</span>
                <span>{clase.disponibles > 0 ? `${clase.disponibles} lugares` : 'Sin cupo'}</span>
              </li>)}
            </ul>
            <Link className='balance-cycle-link' to={token ? flow.bookingPath : flow.registerPath}>{token ? 'Elegir clases' : 'Registrarme para reservar'} <span aria-hidden='true'>→</span></Link>
          </article>
        })}
      </div>
    </section>

    <section className='balance-close'>
      <div><p className='balance-eyebrow'>Tu próximo encuentro</p><h2>Un lugar para moverte.</h2><p>Consultá los horarios y elegí la propuesta que mejor se adapte a vos.</p></div>
      <div className='balance-actions'>
        <Link className='balance-button balance-button-dark' to={actionTarget}>{token ? 'Reservar clases' : 'Crear cuenta para reservar'}</Link>
        {!token && <Link className='balance-text-link' to={`/login?redirect=${encodeURIComponent(bookingPath)}`}>Ya tengo cuenta <span aria-hidden='true'>→</span></Link>}
      </div>
    </section>
  </div>
}

export default BalanceFitboard
