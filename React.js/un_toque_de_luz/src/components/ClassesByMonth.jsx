import React, { useState } from 'react'
import { formatPeriod } from './payments/shared'

const weekdays = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado']
const slotOf = clase => {
  const day = new Date(`${clase.fecha}T12:00:00Z`).getUTCDay()
  return `${day} ${clase.hora_inicio.slice(0, 5)}`
}
const slotLabel = slot => {
  const [day, time] = slot.split(' ')
  return `${weekdays[day]} ${time}`
}
const dayFormatter = new Intl.DateTimeFormat('es-AR', { weekday: 'long', day: 'numeric', timeZone: 'UTC' })
export const formatDay = date => dayFormatter.format(new Date(`${date}T12:00:00Z`))

const ClassesByMonth = ({ classes, label, renderClass }) => {
  const [selectedMonth, setSelectedMonth] = useState('')
  const [slot, setSlot] = useState('')
  const months = [...new Set(classes.map(clase => clase.fecha.slice(0, 7)))].sort()
  const month = months.includes(selectedMonth) ? selectedMonth : months[0]
  const slots = [...new Set(classes.map(slotOf))].sort()
  const activeSlot = slots.includes(slot) ? slot : ''
  const visible = classes.filter(clase => clase.fecha.startsWith(month) && (!activeSlot || slotOf(clase) === activeSlot))

  return (
    <div className='classes-by-month'>
      <div className='classes-months' role='group' aria-label={`Mes: ${label}`}>
        {months.map(item => (
          <button type='button' key={item} aria-pressed={item === month} onClick={() => setSelectedMonth(item)}>{formatPeriod(item)}</button>
        ))}
      </div>
      {slots.length > 1 && (
        <label className='classes-slot'>Día y horario
          <select value={activeSlot} onChange={event => setSlot(event.target.value)}>
            <option value=''>Todos</option>
            {slots.map(item => <option key={item} value={item}>{slotLabel(item)}</option>)}
          </select>
        </label>
      )}
      {visible.length === 0 ? <p>No hay clases en ese horario este mes.</p> : (
        <ul aria-label={label}>
          {visible.map(clase => <li key={clase.id}>{renderClass(clase)}</li>)}
        </ul>
      )}
    </div>
  )
}

export default ClassesByMonth
