import React, { useState } from 'react'
import axios from '../api/axios'
import useSWR from 'swr'
import fetcher from '../api/fetcher'
import { BsCalendar2Week, BsCheck2Circle, BsPlusLg, BsSlashCircle } from 'react-icons/bs'
import '../Styles/Reservas.css'
import { formatPeriod } from '../components/payments/shared'

const weekdays = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
const blankSchedule = { dia_semana: '1', hora_inicio: '18:00', duracion_min: '60', nivel: '', profesor: '', cupo: '10', activo: true }
const blankCycle = { nombre: '', tipo: 'yoga', descripcion: '', fecha_inicio: '', fecha_fin: '', clases_por_semana: '2', horario_ids: [], precio: '', precio_clase_individual: '' }
const tiposCiclo = { yoga: 'Yoga', balance_fitboard: 'Balance Fitboard', otros: 'Otros' }
const blankHoliday = { fecha: '', descripcion: '' }
const requestError = error => {
  const validation = error.response?.data?.errors
  return validation ? Object.values(validation).flat().join(' ') : error.response?.data?.message || error.message || 'No se pudo completar la solicitud.'
}
const formatDate = date => new Intl.DateTimeFormat('es-AR', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${date}T12:00:00Z`))
const monthFromNow = offset => {
  const today = new Date()
  const month = new Date(today.getFullYear(), today.getMonth() + offset, 1)
  return `${month.getFullYear()}-${String(month.getMonth() + 1).padStart(2, '0')}`
}
const formatClassDate = date => new Intl.DateTimeFormat('es-AR', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${date}T12:00:00Z`))
const fetchClasses = async ([url, params]) => {
  const { data } = await axios.get(url, { params })
  return data
}

const BookingAdmin = () => {
  const [scheduleForm, setScheduleForm] = useState(blankSchedule)
  const [cycleForm, setCycleForm] = useState(blankCycle)
  const [holidayForm, setHolidayForm] = useState(blankHoliday)
  const [editingScheduleId, setEditingScheduleId] = useState(null)
  const [editingCycleId, setEditingCycleId] = useState(null)
  const [editingHolidayId, setEditingHolidayId] = useState(null)
  const [changingTime, setChangingTime] = useState(null)
  const [extendingCycle, setExtendingCycle] = useState(null)
  const [changingFee, setChangingFee] = useState(null)
  const [classFilters, setClassFilters] = useState({ fecha: '', ciclo_id: '' })
  const [saving, setSaving] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const classParams = Object.fromEntries(Object.entries(classFilters).filter(([, value]) => value))
  const { data: schedules = [], error: schedulesError, isLoading: schedulesLoading, mutate: refreshSchedules } = useSWR('api/booking/admin/schedules', fetcher)
  const { data: cycles = [], error: cyclesError, isLoading: cyclesLoading, mutate: refreshCycles } = useSWR('api/booking/admin/cycles', fetcher)
  const { data: classes = [], error: classesError, isLoading: classesLoading, mutate: refreshClasses } = useSWR(['api/booking/admin/classes', classParams], fetchClasses)
  const { data: holidays = [], error: holidaysError, isLoading: holidaysLoading, mutate: refreshHolidays } = useSWR('api/booking/admin/holidays', fetcher)
  const [classMonth, setClassMonth] = useState('')
  const classMonths = [...new Set(classes.map(item => item.fecha.slice(0, 7)))].sort()
  const activeMonth = classMonth === 'todos' || classMonths.includes(classMonth)
    ? classMonth
    : classMonths.find(month => month >= monthFromNow(0)) || classMonths[classMonths.length - 1] || 'todos'
  const visibleClasses = activeMonth === 'todos' ? classes : classes.filter(item => item.fecha.startsWith(activeMonth))
  const loading = schedulesLoading || cyclesLoading || classesLoading || holidaysLoading
  const loadError = schedulesError || cyclesError || classesError || holidaysError
  const displayError = error || (loadError ? requestError(loadError) : '')
  const refresh = () => Promise.all([refreshSchedules(), refreshCycles(), refreshClasses(), refreshHolidays()])
  const editingCycle = cycles.find(cycle => cycle.id === editingCycleId)
  const cycleSchedulesLocked = Boolean(editingCycle && editingCycle.clases_count > 0)
  const cycleFeeLocked = Boolean(editingCycle && (editingCycle.inscripciones_count > 0 || editingCycle.proxima_cuota))
  const validCycleSelection = cycleForm.horario_ids.length === Number(cycleForm.clases_por_semana)

  const runAction = async (key, action, successMessage, refreshData = refresh) => {
    setSaving(key)
    setError('')
    setNotice('')
    try {
      const result = await action()
      setNotice(typeof successMessage === 'function' ? successMessage(result?.data) : successMessage)
      await refreshData()
      return true
    } catch (requestErrorValue) {
      setError(requestError(requestErrorValue))
      return false
    } finally {
      setSaving('')
    }
  }

  const createSchedule = event => {
    event.preventDefault()
    const payload = { ...scheduleForm, dia_semana: Number(scheduleForm.dia_semana), duracion_min: Number(scheduleForm.duracion_min), cupo: Number(scheduleForm.cupo) }
    const updating = Boolean(editingScheduleId)
    const actionKey = updating ? `schedule-update-${editingScheduleId}` : 'schedule-create'
    const action = updating
      ? () => axios.patch(`api/booking/admin/schedules/${editingScheduleId}`, payload)
      : () => axios.post('api/booking/admin/schedules', payload)
    runAction(actionKey, action, updating ? 'Horario actualizado.' : 'Horario recurrente creado.')
      .then(success => {
        if (success) {
          setScheduleForm(blankSchedule)
          setEditingScheduleId(null)
        }
      })
  }

  const createCycle = event => {
    event.preventDefault()
    const payload = {
      ...cycleForm,
      clases_por_semana: Number(cycleForm.clases_por_semana),
      horario_ids: cycleForm.horario_ids.map(Number),
      precio: Number(cycleForm.precio),
      precio_clase_individual: Number(cycleForm.precio_clase_individual),
    }
    const updating = Boolean(editingCycleId)
    const actionKey = updating ? `cycle-update-${editingCycleId}` : 'cycle-create'
    const action = updating
      ? () => axios.patch(`api/booking/admin/cycles/${editingCycleId}`, payload)
      : () => axios.post('api/booking/admin/cycles', payload)
    runAction(actionKey, action, updating ? 'Clases mensuales actualizadas.' : 'Clases mensuales creadas; generá las clases para habilitar inscripciones.')
      .then(success => {
        if (success) {
          setCycleForm(blankCycle)
          setEditingCycleId(null)
        }
      })
  }

  const editSchedule = schedule => {
    setEditingScheduleId(schedule.id)
    setScheduleForm({
      dia_semana: String(schedule.dia_semana),
      hora_inicio: schedule.hora_inicio.slice(0, 5),
      duracion_min: String(schedule.duracion_min),
      nivel: schedule.nivel || '',
      profesor: schedule.profesor || '',
      cupo: String(schedule.cupo),
      activo: schedule.activo,
    })
  }

  const editCycle = cycle => {
    setEditingCycleId(cycle.id)
    setCycleForm({
      nombre: cycle.nombre,
      tipo: cycle.tipo,
      descripcion: cycle.descripcion || '',
      fecha_inicio: cycle.fecha_inicio.slice(0, 10),
      fecha_fin: cycle.fecha_fin.slice(0, 10),
      clases_por_semana: String(cycle.clases_por_semana),
      horario_ids: (cycle.horarios || []).map(schedule => String(schedule.id)),
      precio: String(cycle.precio),
      precio_clase_individual: cycle.precio_clase_individual == null ? '' : String(cycle.precio_clase_individual),
    })
  }

  const changeCycleTime = event => {
    event.preventDefault()
    const { cycleId, scheduleId, time, notify } = changingTime
    runAction(
      `cycle-time-${cycleId}`,
      () => axios.patch(`api/booking/admin/cycles/${cycleId}/schedules/${scheduleId}/time`, { hora_inicio: time, avisar: notify }),
      result => `Horario actualizado en ${result.clases_actualizadas} clases. ${notify ? `Avisos enviados: ${result.avisos_enviados}; fallidos: ${result.avisos_fallidos.length}.${result.avisos_fallidos.length ? ` Avisá manualmente a: ${result.avisos_fallidos.map(person => `${person.nombre} (${person.email || 'sin correo'})`).join(', ')}.` : ''}` : 'No se enviaron avisos.'}`
    ).then(success => {
      if (success) setChangingTime(null)
    })
  }

  const changeFee = event => {
    event.preventDefault()
    const { cycleId, price, from } = changingFee
    if (!window.confirm(`¿Aplicar la cuota de $${Number(price).toLocaleString('es-AR')} desde ${from.split('-').reverse().join('/')}?`)) return
    runAction(
      `fee-${cycleId}`,
      () => axios.post(`api/booking/admin/cycles/${cycleId}/fee`, { precio: Number(price), desde: from }),
      result => `Cuota actualizada. Cargos modificados: ${result.cargos_actualizados}; sin cambios por tener pagos: ${result.con_pagos}; sin cambios por importe manual: ${result.importe_manual}.`
    ).then(success => {
      if (success) setChangingFee(null)
    })
  }

  const extendCycle = event => {
    event.preventDefault()
    const { cycleId, endDate } = extendingCycle
    runAction(
      `extend-${cycleId}`,
      () => axios.post(`api/booking/admin/cycles/${cycleId}/extend`, { fecha_fin: endDate }),
      result => `Período ampliado: ${result.created} clases nuevas. Los alumnos existentes deben inscribirse a los meses adicionales.`
    ).then(success => {
      if (success) setExtendingCycle(null)
    })
  }

  const toggleCycleSchedule = scheduleId => {
    setCycleForm(current => {
      const selected = current.horario_ids
      const exists = selected.includes(String(scheduleId))
      if (!exists && selected.length >= Number(current.clases_por_semana)) return current
      return {
        ...current,
        horario_ids: exists ? selected.filter(id => id !== String(scheduleId)) : [...selected, String(scheduleId)],
      }
    })
  }

  const createHoliday = event => {
    event.preventDefault()
    const updating = Boolean(editingHolidayId)
    const actionKey = updating ? `holiday-update-${editingHolidayId}` : 'holiday-create'
    const action = updating
      ? () => axios.patch(`api/booking/admin/holidays/${editingHolidayId}`, holidayForm)
      : () => axios.post('api/booking/admin/holidays', holidayForm)
    runAction(actionKey, action, updating ? 'Feriado actualizado.' : 'Feriado agregado al calendario.')
      .then(success => {
        if (success) {
          setHolidayForm(blankHoliday)
          setEditingHolidayId(null)
        }
      })
  }

  const editHoliday = holiday => {
    setEditingHolidayId(holiday.id)
    setHolidayForm({ fecha: holiday.fecha.slice(0, 10), descripcion: holiday.descripcion || '' })
  }

  const generateCycle = async cycle => {
    const generated = await runAction(
      `generate-${cycle.id}`,
      () => axios.post(`api/booking/admin/cycles/${cycle.id}/classes/generate`),
      result => `Clases generadas: ${result?.created || 0}; existentes: ${result?.skipped || 0}.`,
      () => refreshCycles()
    )

    if (generated) {
      setClassFilters(current => ({ ...current, ciclo_id: String(cycle.id) }))
    }
  }

  const toggleCycle = cycle => runAction(`toggle-cycle-${cycle.id}`,
    () => axios.patch(`api/booking/admin/cycles/${cycle.id}`, { activo: !cycle.activo }),
    cycle.activo ? 'Clases mensuales pausadas.' : 'Clases mensuales activadas.'
  )

  const deleteCycle = cycle => {
    if (!window.confirm(`¿Eliminar ${cycle.nombre} de la administración? Se conservarán sus clases, reservas, créditos e historial.`)) return
    return runAction(`delete-cycle-${cycle.id}`,
      () => axios.delete(`api/booking/admin/cycles/${cycle.id}`),
      'Eliminado de la administración; el historial se conserva.'
    )
  }

  const deactivateSchedule = schedule => runAction(`schedule-${schedule.id}`,
    () => axios.delete(`api/booking/admin/schedules/${schedule.id}`),
    'Horario desactivado. Las clases ya generadas conservan su configuración.'
  )

  const removeHoliday = holiday => runAction(`holiday-${holiday.id}`,
    () => axios.delete(`api/booking/admin/holidays/${holiday.id}`),
    'Feriado quitado del calendario.'
  )

  const cancelClass = classItem => {
    if (!window.confirm('¿Cancelar esta clase? Se cancelarán sus reservas activas y se emitirán o devolverán los créditos correspondientes.')) return
    return runAction(`cancel-class-${classItem.id}`,
      () => axios.patch(`api/booking/admin/classes/${classItem.id}/cancel`),
      'Clase cancelada; las reservas activas recibieron créditos.'
    )
  }

  const completeClass = classItem => runAction(`complete-class-${classItem.id}`,
    () => axios.post(`api/booking/admin/classes/${classItem.id}/complete`),
    'Clase marcada como realizada.'
  )

  const setAttendance = (reservation, state) => runAction(`attendance-${reservation.id}`,
    () => axios.patch(`api/booking/admin/reservations/${reservation.id}/attendance`, { estado: state }),
    'Asistencia actualizada.'
  )

  return (
    <section className='booking-page booking-admin-page' aria-labelledby='booking-admin-title'>
      <header className='booking-heading'>
        <p className='booking-eyebrow'>Administración</p>
        <h1 id='booking-admin-title'>Clases mensuales y reservas</h1>
        <p>Configurá horarios semanales, generá clases y gestioná feriados y asistencia.</p>
      </header>
      {displayError && <p className='booking-message booking-message-error' role='alert'>{displayError}</p>}
      {notice && <p className='booking-message booking-message-success' role='status'>{notice}</p>}

      <div className='booking-admin-grid'>
        <section className='booking-section' aria-labelledby='schedules-title'>
          <div className='booking-section-heading'><div><p className='booking-eyebrow'>Base recurrente</p><h2 id='schedules-title'>Horarios semanales</h2></div></div>
          <form className='booking-admin-form' onSubmit={createSchedule}>
            <label>Día de la semana
              <select value={scheduleForm.dia_semana} onChange={event => setScheduleForm(current => ({ ...current, dia_semana: event.target.value }))}>
                {weekdays.map((day, index) => <option value={index} key={day}>{day}</option>)}
              </select>
            </label>
            <label>Hora de inicio<input type='time' value={scheduleForm.hora_inicio} onChange={event => setScheduleForm(current => ({ ...current, hora_inicio: event.target.value }))} required /></label>
            <label>Duración (min)<input type='number' min='1' max='1440' value={scheduleForm.duracion_min} onChange={event => setScheduleForm(current => ({ ...current, duracion_min: event.target.value }))} required /></label>
            <label>Cupo<input type='number' min='1' value={scheduleForm.cupo} onChange={event => setScheduleForm(current => ({ ...current, cupo: event.target.value }))} required /></label>
            <label>Nivel<input value={scheduleForm.nivel} onChange={event => setScheduleForm(current => ({ ...current, nivel: event.target.value }))} placeholder='Todos los niveles' /></label>
            <label>Profesor/a<input value={scheduleForm.profesor} onChange={event => setScheduleForm(current => ({ ...current, profesor: event.target.value }))} /></label>
            <button className='booking-button booking-button-primary booking-form-wide' type='submit' disabled={Boolean(saving)}>
              <BsPlusLg aria-hidden='true' /> {saving === (editingScheduleId ? `schedule-update-${editingScheduleId}` : 'schedule-create') ? 'Guardando...' : editingScheduleId ? 'Guardar horario' : 'Agregar horario'}
            </button>
            {editingScheduleId && <button className='booking-text-button booking-form-wide' type='button' onClick={() => { setEditingScheduleId(null); setScheduleForm(blankSchedule) }}>Cancelar edición</button>}
          </form>
          <div className='booking-admin-list'>
            {schedules.map(schedule => (
              <div className='booking-admin-list-row' key={schedule.id}>
                <div><strong>{weekdays[schedule.dia_semana]} · {schedule.hora_inicio.slice(0, 5)}</strong><span>{schedule.duracion_min} min · {schedule.cupo} lugares · {schedule.nivel || 'Todos los niveles'} · {schedule.profesor || 'Sin profesor asignado'}</span></div>
                <div className='booking-row-actions'>
                  <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => editSchedule(schedule)}>Editar</button>
                  {schedule.activo
                    ? <button className='booking-text-button booking-text-button-danger' type='button' disabled={Boolean(saving)} onClick={() => deactivateSchedule(schedule)}>Desactivar</button>
                    : <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => runAction(`schedule-${schedule.id}`, () => axios.patch(`api/booking/admin/schedules/${schedule.id}`, { activo: true }), 'Horario activado.')}>Activar</button>}
                </div>
                {!schedule.activo && <span className='booking-status booking-status-inactivo'>Inactivo</span>}
              </div>
            ))}
          </div>
        </section>

        <section className='booking-section' aria-labelledby='cycles-title'>
          <div className='booking-section-heading'><div><p className='booking-eyebrow'>Período de reserva</p><h2 id='cycles-title'>Clases mensuales</h2></div></div>
          <form className='booking-admin-form' onSubmit={createCycle}>
            <label className='booking-form-wide'>Nombre<input value={cycleForm.nombre} onChange={event => setCycleForm(current => ({ ...current, nombre: event.target.value }))} required maxLength='255' /></label>
            <label>Tipo de clase<select value={cycleForm.tipo} onChange={event => setCycleForm(current => ({ ...current, tipo: event.target.value }))} required>
              {Object.entries(tiposCiclo).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
            </select></label>
            <label className='booking-form-wide'>Descripción (opcional)<textarea value={cycleForm.descripcion} onChange={event => setCycleForm(current => ({ ...current, descripcion: event.target.value }))} maxLength='2000' rows='3' /></label>
            <label>Fecha de inicio<input type='date' value={cycleForm.fecha_inicio} onChange={event => setCycleForm(current => ({ ...current, fecha_inicio: event.target.value }))} required /></label>
            <label>Fecha de fin<input type='date' min={cycleForm.fecha_inicio} value={cycleForm.fecha_fin} onChange={event => setCycleForm(current => ({ ...current, fecha_fin: event.target.value }))} required /></label>
            <label>Clases por semana<input type='number' min='1' max='7' value={cycleForm.clases_por_semana} onChange={event => setCycleForm(current => ({ ...current, clases_por_semana: event.target.value }))} required /></label>
            <label>Cuota mensual<input type='number' min='0' step='0.01' value={cycleForm.precio} onChange={event => setCycleForm(current => ({ ...current, precio: event.target.value }))} disabled={cycleFeeLocked} title={cycleFeeLocked ? 'Para cambiarla usá «Actualizar cuota».' : undefined} required /></label>
            <label>Precio por clase individual<input type='number' min='0' step='0.01' value={cycleForm.precio_clase_individual} onChange={event => setCycleForm(current => ({ ...current, precio_clase_individual: event.target.value }))} required /></label>
            <fieldset className='booking-schedule-options booking-form-wide' aria-describedby='cycle-schedule-count'>
              <legend>Horarios semanales</legend>
              {schedules.length === 0 ? <p className='booking-muted'>Primero creá horarios semanales activos.</p> : schedules.map(schedule => {
                const scheduleId = String(schedule.id)
                const selected = cycleForm.horario_ids.includes(scheduleId)
                const unavailable = !schedule.activo && !selected
                const selectionLimitReached = !selected && cycleForm.horario_ids.length >= Number(cycleForm.clases_por_semana)
                return (
                  <label className={`booking-schedule-option${selected ? ' is-selected' : ''}`} key={schedule.id}>
                    <input
                      type='checkbox'
                      checked={selected}
                      disabled={cycleSchedulesLocked || unavailable || selectionLimitReached}
                      onChange={() => toggleCycleSchedule(schedule.id)}
                    />
                    <span className='booking-schedule-main'>
                      <strong>{weekdays[schedule.dia_semana]} · {(editingCycle?.horarios?.find(item => item.id === schedule.id)?.pivot?.hora_inicio || schedule.hora_inicio).slice(0, 5)}</strong>
                      <span>{schedule.duracion_min} min · {schedule.cupo} lugares</span>
                    </span>
                    <span className='booking-schedule-side'>
                      {schedule.nivel || 'Todos los niveles'}
                      {!schedule.activo && <small>Inactivo</small>}
                    </span>
                  </label>
                )
              })}
              <p id='cycle-schedule-count' className={validCycleSelection ? 'booking-selection-valid' : 'booking-muted'}>
                Seleccionados: {cycleForm.horario_ids.length} de {cycleForm.clases_por_semana}
                {cycleSchedulesLocked && ' · Para modificar la hora de las próximas clases usá «Cambiar horario»'}
              </p>
            </fieldset>
            <button className='booking-button booking-button-primary booking-form-wide' type='submit' disabled={Boolean(saving) || !validCycleSelection}>
              <BsPlusLg aria-hidden='true' /> {saving === (editingCycleId ? `cycle-update-${editingCycleId}` : 'cycle-create') ? 'Guardando...' : editingCycleId ? 'Guardar cambios' : 'Crear clases mensuales'}
            </button>
            {editingCycleId && <button className='booking-text-button booking-form-wide' type='button' onClick={() => { setEditingCycleId(null); setCycleForm(blankCycle) }}>Cancelar edición</button>}
          </form>
          <div className='booking-admin-list'>
            {cycles.map(cycle => (
              <div className={`booking-admin-list-row${changingTime?.cycleId === cycle.id || changingFee?.cycleId === cycle.id || extendingCycle?.cycleId === cycle.id ? ' booking-cycle-form-open' : ''}`} key={cycle.id}>
                <div><strong>{cycle.nombre}</strong><span>{tiposCiclo[cycle.tipo]} · {formatDate(cycle.fecha_inicio)} a {formatDate(cycle.fecha_fin)} · {cycle.clases_por_semana} días/semana · Cuota mensual: ${Number(cycle.precio).toLocaleString('es-AR')}{cycle.proxima_cuota && ` (desde ${cycle.proxima_cuota.desde.split('-').reverse().join('/')}: $${Number(cycle.proxima_cuota.precio).toLocaleString('es-AR')})`} · Individual: {cycle.precio_clase_individual == null ? 'Sin configurar' : `$${Number(cycle.precio_clase_individual).toLocaleString('es-AR')}`}</span>{cycle.descripcion && <small>{cycle.descripcion}</small>}<small>{(cycle.horarios || []).map(schedule => `${weekdays[schedule.dia_semana]} ${(schedule.pivot?.hora_inicio || schedule.hora_inicio).slice(0, 5)}`).join(' · ') || 'Sin horarios seleccionados'}</small><small>{cycle.clases_count} clases ({cycle.clases_programadas_count} programadas) · {cycle.inscripciones_count} inscripciones</small></div>
                <div className='booking-row-actions'>
                  <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => editCycle(cycle)}>Editar</button>
                  <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => { setChangingTime(null); setExtendingCycle(null); setChangingFee({ cycleId: cycle.id, price: '', from: monthFromNow(1) }) }}>Actualizar cuota</button>
                  {cycle.clases_count > 0 && cycle.horarios?.length > 0 && <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => { setChangingFee(null); setExtendingCycle(null); setChangingTime({ cycleId: cycle.id, scheduleId: String(cycle.horarios[0].id), time: (cycle.horarios[0].pivot?.hora_inicio || cycle.horarios[0].hora_inicio).slice(0, 5), notify: false }) }}>Cambiar horario</button>}
                  {cycle.clases_count > 0 && <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => { setChangingTime(null); setChangingFee(null); setExtendingCycle({ cycleId: cycle.id, endDate: '' }) }}>Ampliar período</button>}
                  <button className='booking-text-button' type='button' disabled={Boolean(saving) || !cycle.horarios?.length} onClick={() => generateCycle(cycle)}>{saving === `generate-${cycle.id}` ? 'Generando...' : 'Generar clases'}</button>
                  <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => toggleCycle(cycle)}>{cycle.activo ? 'Pausar' : 'Activar'}</button>
                  <button
                    className='booking-text-button booking-text-button-danger'
                    type='button'
                    disabled={Boolean(saving) || cycle.activo || cycle.clases_programadas_count > 0}
                    title={cycle.activo
                      ? 'Pausá las clases antes de eliminarlas.'
                      : cycle.clases_programadas_count > 0
                        ? 'Cancelá todas las clases programadas antes de eliminarlo.'
                        : 'Se quitarán de administración y se conservará su historial.'}
                    onClick={() => deleteCycle(cycle)}
                  >Eliminar</button>
                  {cycle.activo && <small className='booking-muted'>Pausá las clases para habilitar su eliminación.</small>}
                  {!cycle.activo && cycle.clases_programadas_count > 0 && <small className='booking-muted'>Cancelá las clases programadas para habilitar su eliminación.</small>}
                </div>
                {changingTime?.cycleId === cycle.id && (
                  <form className='booking-admin-form' onSubmit={changeCycleTime}>
                    <p className='booking-form-wide booking-muted'>Se actualizarán solo las próximas clases programadas de este grupo. Las reservas se conservan; el día y las clases anteriores no cambian.</p>
                    <label>Horario
                      <select value={changingTime.scheduleId} onChange={event => {
                        const schedule = cycle.horarios.find(item => String(item.id) === event.target.value)
                        setChangingTime(current => ({ ...current, scheduleId: event.target.value, time: (schedule.pivot?.hora_inicio || schedule.hora_inicio).slice(0, 5) }))
                      }}>
                        {cycle.horarios.map(schedule => <option value={schedule.id} key={schedule.id}>{weekdays[schedule.dia_semana]} · {(schedule.pivot?.hora_inicio || schedule.hora_inicio).slice(0, 5)}</option>)}
                      </select>
                    </label>
                    <label>Nueva hora<input type='time' required value={changingTime.time} onChange={event => setChangingTime(current => ({ ...current, time: event.target.value }))} /></label>
                    <label className='booking-form-wide booking-notify-option'><input type='checkbox' checked={changingTime.notify} onChange={event => setChangingTime(current => ({ ...current, notify: event.target.checked }))} /> Avisar por correo a las personas con reservas afectadas</label>
                    <button className='booking-button booking-button-primary' type='submit' disabled={Boolean(saving)}>{saving === `cycle-time-${cycle.id}` ? 'Guardando...' : 'Guardar horario'}</button>
                    <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => setChangingTime(null)}>Cancelar</button>
                  </form>
                )}
                {changingFee?.cycleId === cycle.id && (
                  <form className='booking-admin-form' onSubmit={changeFee}>
                    <p className='booking-form-wide booking-muted'>Se actualizan las cuotas sin pagos desde el mes elegido. Las pagadas, con pagos parciales o con importe cargado a mano no cambian.</p>
                    <label>Nueva cuota mensual<input type='number' min='0.01' step='0.01' required value={changingFee.price} onChange={event => setChangingFee(current => ({ ...current, price: event.target.value }))} /></label>
                    <label>Rige desde<input type='month' required min={monthFromNow(0)} value={changingFee.from} onChange={event => setChangingFee(current => ({ ...current, from: event.target.value }))} /></label>
                    <button className='booking-button booking-button-primary' type='submit' disabled={Boolean(saving)}>{saving === `fee-${cycle.id}` ? 'Guardando...' : 'Guardar cuota'}</button>
                    <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => setChangingFee(null)}>Cancelar</button>
                  </form>
                )}
                {extendingCycle?.cycleId === cycle.id && (
                  <form className='booking-admin-form' onSubmit={extendCycle}>
                    <p className='booking-form-wide booking-muted'>Se crearán clases después del fin actual, sin reservas ni cargos automáticos. Los alumnos ya inscriptos podrán elegir cada mes adicional.</p>
                    <label>Nueva fecha de fin<input type='date' required min={cycle.fecha_fin.slice(0, 10)} value={extendingCycle.endDate} onChange={event => setExtendingCycle(current => ({ ...current, endDate: event.target.value }))} /></label>
                    <button className='booking-button booking-button-primary' type='submit' disabled={Boolean(saving)}>{saving === `extend-${cycle.id}` ? 'Ampliando...' : 'Generar clases adicionales'}</button>
                    <button className='booking-text-button booking-form-wide' type='button' disabled={Boolean(saving)} onClick={() => setExtendingCycle(null)}>Cancelar</button>
                  </form>
                )}
              </div>
            ))}
          </div>
        </section>

        <section className='booking-section' aria-labelledby='holidays-title'>
          <div className='booking-section-heading'><div><p className='booking-eyebrow'>Calendario</p><h2 id='holidays-title'>Feriados</h2><p className='booking-muted'>Cargalos antes de generar las clases; las fechas ya generadas no se modifican.</p></div></div>
          <form className='booking-admin-form booking-holiday-form' onSubmit={createHoliday}>
            <label>Fecha<input type='date' value={holidayForm.fecha} onChange={event => setHolidayForm(current => ({ ...current, fecha: event.target.value }))} required /></label>
            <label>Descripción<input value={holidayForm.descripcion} onChange={event => setHolidayForm(current => ({ ...current, descripcion: event.target.value }))} maxLength='255' /></label>
            <button className='booking-button booking-button-primary' type='submit' disabled={saving === (editingHolidayId ? `holiday-update-${editingHolidayId}` : 'holiday-create')}>
              {editingHolidayId ? 'Guardar cambios' : 'Agregar feriado'}
            </button>
            {editingHolidayId && <button className='booking-text-button' type='button' onClick={() => { setEditingHolidayId(null); setHolidayForm(blankHoliday) }}>Cancelar edición</button>}
          </form>
          <div className='booking-admin-list'>
            {holidays.map(holiday => (
              <div className='booking-admin-list-row' key={holiday.id}>
                <div><strong>{formatDate(holiday.fecha)}</strong><span>{holiday.descripcion || 'Sin descripción'}</span></div>
                <div className='booking-row-actions'>
                  <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => editHoliday(holiday)}>Editar</button>
                  <button className='booking-text-button booking-text-button-danger' type='button' disabled={Boolean(saving)} onClick={() => removeHoliday(holiday)}>Quitar</button>
                </div>
              </div>
            ))}
            {!holidays.length && <p className='booking-muted'>No hay feriados cargados.</p>}
          </div>
        </section>
      </div>

      <section className='booking-section booking-classes-section' aria-labelledby='classes-title'>
        <div className='booking-section-heading'><div><p className='booking-eyebrow'>Operación diaria</p><h2 id='classes-title'>Clases generadas</h2></div>        <span className='booking-count'>{visibleClasses.length} clases</span></div>
        <div className='booking-class-filters'>
                  <label>Mes<select value={activeMonth} onChange={event => setClassMonth(event.target.value)}>
                    <option value='todos'>Todos los meses</option>
                    {classMonths.map(month => <option value={month} key={month}>{formatPeriod(month)}</option>)}
                  </select></label>
          <label>Fecha<input type='date' value={classFilters.fecha} onChange={event => setClassFilters(current => ({ ...current, fecha: event.target.value }))} /></label>
          <label>Clases mensuales<select value={classFilters.ciclo_id} onChange={event => setClassFilters(current => ({ ...current, ciclo_id: event.target.value }))}>
            <option value=''>Todas</option>
            {cycles.map(cycle => <option value={cycle.id} key={cycle.id}>{tiposCiclo[cycle.tipo] ?? 'Tipo no disponible'} · {cycle.nombre}</option>)}
          </select></label>
          {(classFilters.fecha || classFilters.ciclo_id) && <button className='booking-text-button' type='button' onClick={() => setClassFilters({ fecha: '', ciclo_id: '' })}>Limpiar filtros</button>}
        </div>
        {loading ? <p className='booking-muted'>Cargando agenda...</p> : classes.length === 0 ? <p className='booking-empty'>Generá las clases desde Clases mensuales para gestionarlas acá.</p> : (
          <div className='booking-class-list'>
            {visibleClasses.map(classItem => {
              const available = Math.max(0, classItem.cupo - classItem.ocupados)
              const classReservations = (classItem.reservas || []).filter(reservation => ['reservada', 'asistio', 'falto'].includes(reservation.estado))
              return (
                <article className='booking-admin-class' key={classItem.id}>
                  <div className='booking-admin-class-main'>
                    <strong>{formatClassDate(classItem.fecha)} · {classItem.hora_inicio.slice(0, 5)}</strong>
                    <span>{tiposCiclo[classItem.ciclo?.tipo] ?? 'Tipo no disponible'} · {classItem.ciclo?.nombre ?? 'Ciclo no disponible'} · {classItem.duracion_min} min</span>
                    <small>{classItem.profesor || 'Sin profesor'} · {classItem.nivel || 'Todos los niveles'} · {available}/{classItem.cupo} lugares libres</small>
                  </div>
                  <span className={`booking-status booking-status-${classItem.estado}`}>{classItem.estado}</span>
                  <div className='booking-row-actions'>
                    {classItem.estado === 'programada' && <>
                      <button className='booking-text-button booking-text-button-danger' type='button' disabled={Boolean(saving)} onClick={() => cancelClass(classItem)}><BsSlashCircle aria-hidden='true' /> Cancelar</button>
                      {classItem.puede_completarse && <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => completeClass(classItem)}><BsCheck2Circle aria-hidden='true' /> Realizada</button>}
                    </>}
                  </div>
                  <details className='booking-class-roster'>
                    <summary>Alumnos y reservas ({classReservations.length})</summary>
                    <div className='booking-attendance-list'>
                      {classReservations.length === 0 && <p className='booking-muted'>No hay alumnos con reservas activas.</p>}
                      {classReservations.map(reservation => (
                        <div className='booking-attendance-row' key={reservation.id}>
                          <span>{reservation.yoguini?.nombre} {reservation.yoguini?.apellido} · {reservation.estado}</span>
                          {classItem.estado === 'realizada' && reservation.estado === 'reservada' && <span className='booking-row-actions'>
                            <button className='booking-text-button' type='button' disabled={Boolean(saving)} onClick={() => setAttendance(reservation, 'asistio')}>Asistió</button>
                            <button className='booking-text-button booking-text-button-danger' type='button' disabled={Boolean(saving)} onClick={() => setAttendance(reservation, 'falto')}>Faltó</button>
                          </span>}
                        </div>
                      ))}
                    </div>
                  </details>
                </article>
              )
            })}
          </div>
        )}
      </section>
    </section>
  )
}

export default BookingAdmin
