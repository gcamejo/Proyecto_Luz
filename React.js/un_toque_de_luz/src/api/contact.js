export const validateContactPayload = payload => {
  const errors = {}
  const nombre = payload.nombre?.trim() || ''
  const correo = payload.correo?.trim() || ''
  const rubro = payload.rubro || ''
  const mensaje = payload.mensaje?.trim() || ''

  if (nombre.length < 2) errors.nombre = 'Ingresá tu nombre (mínimo 2 caracteres).'
  else if (nombre.length > 100) errors.nombre = 'El nombre no puede superar los 100 caracteres.'
  else if (/[\r\n]/.test(nombre)) errors.nombre = 'El nombre no puede contener saltos de línea.'

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo) || correo.length > 254) {
    errors.correo = 'Ingresá un correo electrónico válido.'
  }

  if (!['Yoga', 'Muebles LED'].includes(rubro)) errors.rubro = 'Seleccioná un rubro.'

  if (mensaje.length < 10) errors.mensaje = 'Escribí tu consulta (mínimo 10 caracteres).'
  else if (mensaje.length > 3000) errors.mensaje = 'La consulta no puede superar los 3000 caracteres.'

  if (payload.acepta_privacidad !== true) errors.acepta_privacidad = 'Aceptá la Política de Privacidad para enviar la consulta.'

  return errors
}

export const submitContact = async (api, payload) =>
  api.post('api/public/contact', payload)
