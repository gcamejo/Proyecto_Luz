export const requestEmailVerificationCode = (api, email) => api.post('api/email/verification-code', { email })

export const verifyEmailCode = (api, payload) => api.post('api/email/verify', payload)
