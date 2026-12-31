import React from 'react'
import { Link } from 'react-router-dom'
import { useSelector } from 'react-redux'
import useSWR from 'swr'
import fetcher from '../api/fetcher'
import WhatsAppLink from '../components/WhatsAppLink'
import { cycleRegistrationFlow } from '../utils/cycleRegistrationFlow'
import MonthlyClassCard from '../components/MonthlyClassCard'
import '../Styles/BalanceFitboard.css'

const bookingPath = '/reservarCiclo?tipo=balance_fitboard'
const registerPath = `/cargarFicha?redirect=${encodeURIComponent(bookingPath)}&volver=${encodeURIComponent('/balance-fitboard')}`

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
        <p>Conocé las clases mensuales y sus horarios. Al elegir vas a ver también las clases individuales.</p>
      </header>
      {isLoading && <p className='balance-message' role='status'>Cargando clases...</p>}
      {error && <p className='balance-message balance-error' role='alert'>No se pudieron cargar las clases. Intentá nuevamente más tarde.</p>}
      {!isLoading && !error && cycles.length === 0 && <p className='balance-message'>Todavía no hay clases disponibles. Volvé a consultar pronto.</p>}
      <div className='monthly-card-list'>
        {cycles.map(cycle => {
          const flow = cycleRegistrationFlow(cycle.id, { tipo: 'balance_fitboard', returnPath: '/balance-fitboard' })
          return <MonthlyClassCard key={cycle.id} cycle={cycle} to={token ? flow.bookingPath : flow.registerPath} actionLabel={token ? 'Elegir clases' : 'Registrarme para reservar'} />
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
