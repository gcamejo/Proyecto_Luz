import React from 'react'
import { Link } from 'react-router-dom'
import { formatMoney } from '../utils/money'
import '../Styles/MonthlyClassCard.css'

const dateFormatter = new Intl.DateTimeFormat('es-AR', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })
const formatDate = date => dateFormatter.format(new Date(`${date}T12:00:00Z`))

const MonthlyClassCard = ({ cycle, to, actionLabel }) => (
  <article className='monthly-card'>
    <header className='monthly-card-header'>
      <div>
        <p className='monthly-card-eyebrow'>Clases mensuales</p>
        <h3>{cycle.nombre}</h3>
        <p>Del {formatDate(cycle.fecha_inicio)} al {formatDate(cycle.fecha_fin)}</p>
      </div>
      <span className={`monthly-card-badge ${cycle.hay_lugares ? 'is-available' : 'is-full'}`}>
        {cycle.hay_lugares ? 'Con lugares' : 'Sin lugares'}
      </span>
    </header>
    {cycle.descripcion && <p className='monthly-card-description'>{cycle.descripcion}</p>}
    <dl className='monthly-card-prices'>
      <div>
        <dt>Cuota mensual</dt>
        <dd>{formatMoney(cycle.precio)}</dd>
        {cycle.proxima_cuota && <dd className='monthly-card-note'>Desde {cycle.proxima_cuota.desde.split('-').reverse().join('/')}: {formatMoney(cycle.proxima_cuota.precio)}</dd>}
      </div>
      <div>
        <dt>Clase individual</dt>
        <dd>{cycle.precio_clase_individual == null ? 'A consultar' : formatMoney(cycle.precio_clase_individual)}</dd>
      </div>
    </dl>
    <h4>Días y horarios · {cycle.clases_por_semana} {cycle.clases_por_semana === 1 ? 'clase' : 'clases'} por semana</h4>
    <ul className='monthly-card-schedules' aria-label={`Horarios de ${cycle.nombre}`}>
      {cycle.horarios.map((schedule, index) => (
        <li key={`${schedule.dia}-${schedule.hora_inicio}-${index}`}>
          <strong>{schedule.dia}</strong>
          <span><time>{schedule.hora_inicio}</time> · {schedule.duracion_min} min</span>
          <span className={`monthly-card-badge ${schedule.hay_lugares ? 'is-available' : 'is-full'}`}>{schedule.hay_lugares ? 'Disponible' : 'Sin cupo'}</span>
        </li>
      ))}
    </ul>
    <Link className='monthly-card-action' to={to}>{actionLabel} <span aria-hidden='true'>→</span></Link>
  </article>
)

export default MonthlyClassCard
