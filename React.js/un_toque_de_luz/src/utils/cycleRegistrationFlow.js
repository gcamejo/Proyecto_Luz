export const cycleRegistrationFlow = (cycleId, { tipo, returnPath = '/comenzar-yoga' } = {}) => {
  const bookingPath = `/reservarCiclo?ciclo_id=${encodeURIComponent(String(cycleId))}${tipo ? `&tipo=${encodeURIComponent(tipo)}` : ''}`

  return {
    bookingPath,
    registerPath: `/cargarFicha?redirect=${encodeURIComponent(bookingPath)}&volver=${encodeURIComponent(returnPath)}`,
    returnPath,
  }
}

export const filtrarCiclosPorTipo = (cycles, tipo) =>
  tipo ? cycles.filter(cycle => cycle.tipo === tipo) : cycles

export const prioritizeCycle = (cycles, selectedCycleId) => {
  if (!selectedCycleId) return cycles

  const selectedCycle = cycles.find(cycle => String(cycle.id) === String(selectedCycleId))
  if (!selectedCycle) return cycles

  return [selectedCycle, ...cycles.filter(cycle => String(cycle.id) !== String(selectedCycleId))]
}