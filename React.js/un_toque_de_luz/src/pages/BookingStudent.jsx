import React, { useState } from 'react'
import { useLocation } from 'react-router-dom'
import axios from '../api/axios'
import useSWR from 'swr'
import fetcher from '../api/fetcher'
import { filtrarCiclosPorTipo, prioritizeCycle } from '../utils/cycleRegistrationFlow'
import { BsCalendar2Week, BsClock, BsPeople } from 'react-icons/bs'
import ClassesByMonth, { formatDay } from '../components/ClassesByMonth'
import '../Styles/Reservas.css'
import '../Styles/ClassesByMonth.css'

const weekdays = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
const requestError = error => {
  const validation = error.response?.data?.errors
  return validation ? Object.values(validation).flat().join(' ') : error.response?.data?.message || error.message || 'No se pudo completar la solicitud.'
}
const formatDate = date => new Intl.DateTimeFormat('es-AR', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${date}T12:00:00Z`))
const formatClassDate = date => new Intl.DateTimeFormat('es-AR', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${date}T12:00:00Z`))
const scheduleOptions = cycle => {
  const schedules = new Map()
  cycle.clases?.forEach(clase => {
    if (!clase.horario) return
    if (!schedules.has(clase.horario_id)) schedules.set(clase.horario_id, { horario: clase.horario, classes: [] })
    schedules.get(clase.horario_id).classes.push(clase)
  })
  return [...schedules.values()].sort((a, b) => a.horario.dia_semana - b.horario.dia_semana || a.horario.hora_inicio.localeCompare(b.horario.hora_inicio))
}

const BookingStudent = () => {
  const location = useLocation()
  const params = new URLSearchParams(location.search)
  const preselectedCycleId = params.get('ciclo_id')
  const requestedType = params.get('tipo') ?? 'yoga'
  const invalidType = !['yoga', 'balance_fitboard', 'otros'].includes(requestedType)
  const [selectedSchedules, setSelectedSchedules] = useState({})
  const [savingCycle, setSavingCycle] = useState(null)
  const [savingClass, setSavingClass] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const { data: cycles = [], error: loadError, isLoading: loading, mutate: refreshCycles } = useSWR('api/booking/cycles/active', fetcher)
  const displayedCycles = invalidType ? [] : prioritizeCycle(filtrarCiclosPorTipo(cycles, requestedType), preselectedCycleId)

  const toggleSchedule = (cycleId, scheduleId) => {
    setSelectedSchedules(current => {
      const selected = current[cycleId] || []
      const exists = selected.includes(scheduleId)
      return { ...current, [cycleId]: exists ? selected.filter(id => id !== scheduleId) : [...selected, scheduleId] }
    })
  }

  const enroll = async event => {
    event.preventDefault()
    const cycleId = event.currentTarget.dataset.cycleId
    const scheduleIds = selectedSchedules[cycleId] || []
    const cycle = cycles.find(item => String(item.id) === cycleId)
    if (!cycle || scheduleIds.length !== cycle.clases_por_semana) return

    setSavingCycle(cycleId)
    setError('')
    setNotice('')
    try {
      await axios.post(`api/booking/cycles/${cycleId}/enroll`, { horario_ids: scheduleIds })
      setNotice(`Inscripción confirmada para ${cycle.nombre}. Tus cuotas mensuales figuran en Mis pagos.`)
      setSelectedSchedules(current => ({ ...current, [cycleId]: [] }))
      await refreshCycles()
    } catch (requestErrorValue) {
      setError(requestError(requestErrorValue))
    } finally {
      setSavingCycle(null)
    }
  }

  const enrollIndividualClass = async classItem => {
    setSavingClass(classItem.id)
    setError('')
    setNotice('')
    try {
      await axios.post(`api/booking/classes/${classItem.id}/enroll`)
      setNotice(`Inscripción individual confirmada para el ${formatClassDate(classItem.fecha)}.`)
      await refreshCycles()
    } catch (requestErrorValue) {
      setError(requestError(requestErrorValue))
    } finally {
      setSavingClass(null)
    }
  }

  return (
    <section className='booking-page booking-student-page' aria-labelledby='booking-title'>
      <header className='booking-heading'>
        <p className='booking-eyebrow'>Práctica semanal</p>
        <h1 id='booking-title'>{requestedType === 'balance_fitboard' ? 'Reservá tus clases de Balance Fitboard' : requestedType === 'yoga' ? 'Reservá tus clases de Yoga' : 'Reservá tus clases'}</h1>
        <p>Inscribite a clases mensuales con días fijos o elegí clases individuales.</p>
      </header>
      {(error || loadError) && <p className='booking-message booking-message-error' role='alert'>{error || requestError(loadError)}</p>}
      {invalidType && <p className='booking-message booking-message-error' role='alert'>La categoría solicitada no es válida.</p>}
      {notice && <p className='booking-message booking-message-success' role='status'>{notice}</p>}
      {loading ? <p className='booking-message' role='status'>      Cargando clases disponibles...</p> : displayedCycles.length === 0 ? (
              <div className='booking-empty'><h2>No hay clases mensuales abiertas</h2><p>Cuando haya nuevas fechas disponibles, aparecerán acá.</p></div>
      ) : (
        <>
        <nav className='booking-choice-nav' aria-label='Opciones de reserva'>
          <a href='#booking-cycles-title'>Elegir clases mensuales <span aria-hidden='true'>↓</span></a>
          <a href='#booking-individual-title'>Elegir clases individuales <span aria-hidden='true'>↓</span></a>
        </nav>
        <section className='booking-offer-section' aria-labelledby='booking-cycles-title'>
          <div className='booking-section-heading'>
            <div><p className='booking-eyebrow'>Días fijos</p><h2             id='booking-cycles-title'>Clases mensuales</h2></div>
          </div>
                      <p className='booking-muted'>La inscripción reserva cada clase futura de los horarios elegidos y genera una cuota por mes. Si te inscribís después del día 15, la cuota de ese mes es la mitad.</p>
          <div className='booking-cycle-list'>
          {displayedCycles.map(cycle => {
            const isPreselected = String(cycle.id) === String(preselectedCycleId)
            const schedules = scheduleOptions(cycle)
            const selected = selectedSchedules[cycle.id] || []
            const correctSelection = selected.length === cycle.clases_por_semana
            return (
              <article className={`booking-cycle${isPreselected ? ' booking-cycle-preselected' : ''}`} key={cycle.id}>
                <div className='booking-cycle-header'>
                  <div>
                    <p className='booking-eyebrow'>{isPreselected ? 'Clases seleccionadas' : 'Clases mensuales'}</p>
                    <h3>{cycle.nombre}</h3>
                  </div>
                  <div className='booking-price-block'><span>Cuota mensual</span><p className='booking-price'>${Number(cycle.precio).toLocaleString('es-AR')}</p>{cycle.proxima_cuota && <small>Desde {cycle.proxima_cuota.desde.split('-').reverse().join('/')}: ${Number(cycle.proxima_cuota.precio).toLocaleString('es-AR')}</small>}</div>
                </div>
                {cycle.descripcion && <p className='booking-muted'>{cycle.descripcion}</p>}
                <div className='booking-cycle-meta'>
                  <span><BsCalendar2Week aria-hidden='true' /> {formatDate(cycle.fecha_inicio)} a {formatDate(cycle.fecha_fin)}</span>
                  <span><BsPeople aria-hidden='true' /> {cycle.clases_por_semana} {cycle.clases_por_semana === 1 ? 'día fijo' : 'días fijos'} por semana</span>
                </div>
                <form className='booking-enroll-form' data-cycle-id={cycle.id} onSubmit={enroll}>
                  <fieldset className='booking-schedule-options'>
                    <legend>Horarios disponibles</legend>
                    {schedules.length === 0 ? <p className='booking-muted'>Todavía no se generaron clases.</p> : schedules.map(({ horario, classes }) => {
                      const fullCount = classes.filter(clase => clase.disponibles <= 0).length
                      const scheduleId = horario.id
                      return (
                        <label className={`booking-schedule-option${selected.includes(scheduleId) ? ' is-selected' : ''}`} key={scheduleId}>
                          <input
                            type='checkbox'
                            checked={selected.includes(scheduleId)}
                            onChange={() => toggleSchedule(cycle.id, scheduleId)}
                            aria-label={`${weekdays[horario.dia_semana]} ${horario.hora_inicio.slice(0, 5)}`}
                          />
                          <span className='booking-schedule-main'>
                            <strong>{weekdays[horario.dia_semana]}</strong>
                            <span><BsClock aria-hidden='true' /> {horario.hora_inicio.slice(0, 5)} · {horario.duracion_min} min</span>
                          </span>
                          <span className='booking-schedule-side'>
                            <span>{horario.nivel || 'Todos los niveles'}</span>
                            <small>{classes.length} clases futuras{fullCount ? ` · ${fullCount} completa${fullCount === 1 ? '' : 's'}` : ''}</small>
                          </span>
                        </label>
                      )
                    })}
                  </fieldset>
                  <div className='booking-enroll-footer'>
                    <p className={correctSelection ? 'booking-selection-valid' : 'booking-muted'}>
                      Elegidos: {selected.length} de {cycle.clases_por_semana}
                    </p>
                    <button className='booking-button booking-button-primary' type='submit' disabled={!correctSelection || savingCycle === String(cycle.id) || schedules.length === 0}>
                      {savingCycle === String(cycle.id) ? 'Reservando...' : 'Inscribirme por mes'}
                    </button>
                  </div>
                </form>
              </article>
            )
          })}
          </div>
        </section>
        <section className='booking-offer-section' aria-labelledby='booking-individual-title'>
          <div className='booking-section-heading'>
            <div><p className='booking-eyebrow'>Elegí tus fechas</p><h2 id='booking-individual-title'>Clases individuales</h2></div>
          </div>
          <p className='booking-muted'>Reservá las clases que prefieras. El precio indicado corresponde a cada clase.</p>
          <div className='booking-cycle-list'>
            {displayedCycles.map(cycle => (
              <article className='booking-cycle' key={cycle.id}>
                <div className='booking-cycle-header'>
                  <div>
                    <p className='booking-eyebrow'>Clase individual</p>
                    <h3>{cycle.nombre}</h3>
                  </div>
                  <div className='booking-price-block'>
                    <span>Precio por clase</span>
                    {cycle.precio_clase_individual == null
                      ? <p className='booking-muted'>Precio no disponible</p>
                      : <p className='booking-price'>${Number(cycle.precio_clase_individual).toLocaleString('es-AR')}</p>}
                  </div>
                </div>
                {cycle.descripcion && <p className='booking-muted'>{cycle.descripcion}</p>}
                <div className='booking-cycle-meta'>
                  <span><BsCalendar2Week aria-hidden='true' /> {formatDate(cycle.fecha_inicio)} a {formatDate(cycle.fecha_fin)}</span>
                </div>
                <div className='booking-individual-classes'>
                  {cycle.clases?.length ? (
                    <ClassesByMonth
                      classes={cycle.clases}
                      label={`Clases individuales de ${cycle.nombre}`}
                      renderClass={classItem => (
                        <>
                          <div>
                            <strong>{formatDay(classItem.fecha)} · {classItem.hora_inicio.slice(0, 5)}</strong>
                            <span>{classItem.duracion_min} min · {classItem.nivel || 'Todos los niveles'} · {classItem.disponibles} lugares disponibles</span>
                          </div>
                          <button
                            className='booking-button booking-button-primary'
                            type='button'
                            disabled={cycle.precio_clase_individual == null || classItem.disponibles <= 0 || classItem.reservada_por_usuario > 0 || savingClass === classItem.id}
                            onClick={() => enrollIndividualClass(classItem)}
                          >
                            {savingClass === classItem.id ? 'Reservando...' : classItem.reservada_por_usuario > 0 ? 'Ya reservada' : classItem.disponibles <= 0 ? 'Sin cupo' : 'Reservar esta clase'}
                          </button>
                        </>
                      )}
                    />
                  ) : <p className='booking-muted'>No hay clases futuras disponibles.</p>}
                </div>
              </article>
            ))}
          </div>
        </section>
        </>
      )}
    </section>
  )
}

export default BookingStudent
