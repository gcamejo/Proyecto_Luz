export const encuentroVacio = { fecha: '', hora_inicio: '', cupo: '', precio: '', sena: '' }

export const datosEncuentro = values => ({
  ...values,
  cupo: Number(values.cupo),
  precio: Number(values.precio),
  sena: Number(values.sena),
})

export const errorSolicitud = error => {
  const errors = error.response?.data?.errors
  if (errors) return Object.values(errors).flat().join(' ')
  if (error.response?.data?.message) return error.response.data.message
  if (error.isAxiosError && !error.response) return 'No se pudo conectar con el servidor. Intentá nuevamente.'
  return error.message || 'No se pudo completar la solicitud.'
}

export const crearReserva = (api, id, email, telefono) =>
  api.post(`api/actividad-encuentros/${id}/reservas`, { email, telefono, acepta_privacidad: true })

export const descripcionEncuentro = encuentro =>
  `${encuentro.fecha?.slice(0, 10)} ${encuentro.hora_inicio?.slice(0, 5)} · Precio: $${encuentro.precio} · Seña: $${encuentro.sena} · Disponibles: ${encuentro.disponibles}`

export const actividadesDeReservas = reservas => {
  const actividades = new Map()
  reservas.forEach(({ encuentro }) => {
    const actividad = encuentro?.actividad
    if (actividad?.id != null) actividades.set(String(actividad.id), actividad)
  })
  return [...actividades.values()]
}

export const filtrarReservasPorActividad = (reservas, actividadId) =>
  actividadId === '' ? reservas : reservas.filter(reserva => String(reserva.encuentro?.actividad?.id) === actividadId)

export const decisionesPagosEliminacion = (pagos, choices) => pagos.map(pago => {
  const eliminar = choices[pago.id]
  if (typeof eliminar !== 'boolean') throw new Error('Elegí qué hacer con cada pago antes de continuar.')
  return { id: pago.id, eliminar }
})
