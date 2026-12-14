import apiClient from './client'

export const sharingApi = {
  generateLinks: (examId, payload) =>
    apiClient.post(`/exams/${examId}/share/generate`, payload).then((r) => r.data.data),

  listLinks: (examId) =>
    apiClient.get(`/exams/${examId}/share/links`).then((r) => r.data.data),

  sendEmail: (payload) =>
    apiClient.post('/share/email', payload).then((r) => r.data.data),

  previewSms: (payload) =>
    apiClient.post('/sms/preview', payload).then((r) => r.data.data),

  sendSms: (payload) =>
    apiClient.post('/sms/send', payload).then((r) => r.data.data),

  processSmsQueue: () =>
    apiClient.post('/sms/queue/process').then((r) => r.data.data),

  listSmsLogs: (limit = 100) =>
    apiClient.get('/sms/logs', { params: { limit } }).then((r) => r.data.data),

  getSmsConfig: () => apiClient.get('/sms/config').then((r) => r.data.data),

  updateSmsConfig: (payload) =>
    apiClient.put('/sms/config', payload).then((r) => r.data.data),

  testSmsConfig: (phone = '') =>
    apiClient.post('/sms/config/test', phone ? { phone } : {}).then((r) => r.data.data),

  getPublicResult: (code) =>
    apiClient.get(`/public/s/${encodeURIComponent(code)}`).then((r) => r.data.data),

  verifyPublicResult: (code, verifyCode) =>
    apiClient.post(`/public/s/${encodeURIComponent(code)}/verify`, { code: verifyCode }).then((r) => r.data.data),
}
