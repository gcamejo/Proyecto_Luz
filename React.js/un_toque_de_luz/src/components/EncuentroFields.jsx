import React from 'react'

const fields = [
  ['fecha', 'Fecha', 'date'],
  ['hora_inicio', 'Hora de inicio', 'time'],
  ['cupo', 'Cupo', 'number'],
  ['precio', 'Precio', 'number'],
  ['sena', 'Seña', 'number'],
]

export default function EncuentroFields({ values, onChange, prefix }) {
  return <div className='encuentro-fields'>
    {fields.map(([name, label, type]) => <div className='actividad-form-field' key={name}>
      <label htmlFor={`${prefix}-${name}`}>{label} *</label>
      <input id={`${prefix}-${name}`} name={name} type={type} value={values[name]} onChange={onChange}
        required min={type === 'number' ? (name === 'cupo' ? 1 : 0) : undefined}
        step={type === 'number' ? (name === 'cupo' ? 1 : '0.01') : undefined} />
    </div>)}
  </div>
}
