import apiClient from './client'

export const examsApi = {
  listTemplates: () => apiClient.get('/templates').then((r) => r.data.data),
  getTemplate: (id) => apiClient.get(`/templates/${id}`).then((r) => r.data.data),
  createTemplate: (payload) => apiClient.post('/templates', payload).then((r) => r.data.data),
  deleteTemplate: (id) => apiClient.delete(`/templates/${id}`).then((r) => r.data.data),

  listExams: (params = {}) => apiClient.get('/exams', { params }).then((r) => r.data.data),
  getExam: (id) => apiClient.get(`/exams/${id}`).then((r) => r.data.data),
  createExam: (payload) => apiClient.post('/exams', payload).then((r) => r.data.data),
  updateExam: (id, payload) => apiClient.put(`/exams/${id}`, payload).then((r) => r.data.data),
  deleteExam: (id) => apiClient.delete(`/exams/${id}`).then((r) => r.data.data),

  updateAnswerKey: (examId, payload) =>
    apiClient.put(`/exams/${examId}/answer-key`, payload).then((r) => r.data.data),

  downloadAnswerKeyTemplate: async (examId) => {
    const res = await apiClient.get(`/exams/${examId}/answer-key/template`, { responseType: 'blob' })
    const url = URL.createObjectURL(res.data)
    const link = document.createElement('a')
    link.href = url
    link.download = `sinav_${examId}_cevap_anahtari.xlsx`
    link.click()
    URL.revokeObjectURL(url)
  },

  importAnswerKey: (examId, booklet, file) => {
    const fd = new FormData()
    fd.append('booklet', booklet)
    fd.append('file', file)
    return apiClient
      .post(`/exams/${examId}/answer-key/import?booklet=${encodeURIComponent(booklet)}`, fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      .then((r) => r.data.data)
  },

  toggleQuestionCancel: (examId, baseQNo, isCancelled) =>
    apiClient
      .post(`/exams/${examId}/questions/${baseQNo}/cancel`, { is_cancelled: isCancelled })
      .then((r) => r.data.data),

  downloadPersonalizedFormsPdf: async (examId, payload = {}) => {
    const res = await apiClient.post(`/exams/${examId}/personalized-forms/pdf`, payload, {
      responseType: 'blob',
    })
    const url = URL.createObjectURL(res.data)
    const link = document.createElement('a')
    link.href = url
    link.download = `kisiye_ozel_optik_formlar_sinav_${examId}.pdf`
    link.click()
    URL.revokeObjectURL(url)
    return Number(res.headers?.['x-student-count'] || 0)
  },
}
