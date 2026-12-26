export const requestPasswordResetCode = (api, email) =>
  api.post('api/password/reset-code', { email })

export const completePasswordReset = (api, payload) =>
  api.post('api/password/reset', payload)
