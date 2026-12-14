import apiClient from './client'

export const omrApi = {
  downloadTemplatePdf: async (templateId, code = 'form', examName = '') => {
    const res = await apiClient.get(`/templates/${templateId}/pdf`, {
      params: examName ? { exam_name: examName } : {},
      responseType: 'blob',
    })
    const url = URL.createObjectURL(res.data)
    const link = document.createElement('a')
    link.href = url
    link.download = `optik_form_${code}.pdf`
    link.click()
    URL.revokeObjectURL(url)
  },

  uploadFile: (examId, file, pageCount = 1, onProgress) => {
    const fd = new FormData()
    fd.append('file', file, file.name || 'form.jpg')
    fd.append('page_count', String(pageCount))
    return apiClient
      .post(`/exams/${examId}/uploads?page_count=${pageCount}`, fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
        onUploadProgress: (e) => {
          if (onProgress && e.total) {
            onProgress(Math.round((e.loaded * 100) / e.total))
          }
        },
      })
      .then((r) => r.data.data)
  },

  fetchUploadBlobUrl: async (uploadId) => {
    const res = await apiClient.get(`/uploads/${uploadId}/file`, { responseType: 'blob' })
    return URL.createObjectURL(res.data)
  },

  bulkSaveResults: (examId, results) =>
    apiClient.post(`/exams/${examId}/results/bulk`, { results }).then((r) => r.data.data),

  listResults: (examId, onlyIssues = false) =>
    apiClient
      .get(`/exams/${examId}/results`, { params: onlyIssues ? { only_issues: 1 } : {} })
      .then((r) => r.data.data),

  updateResultAnswers: (resultId, payload) =>
    apiClient.put(`/results/${resultId}/answers`, payload).then((r) => r.data.data),

  deleteResult: (resultId) =>
    apiClient.delete(`/results/${resultId}`).then((r) => r.data.data),
}
