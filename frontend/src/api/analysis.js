import apiClient from './client'

export const analysisApi = {
  recalculate: (examId) =>
    apiClient.post(`/exams/${examId}/recalculate`).then((r) => r.data.data),

  getQuestions: (examId) =>
    apiClient.get(`/exams/${examId}/analysis/questions`).then((r) => r.data.data),

  getClassesAndQuality: (examId, anonymous = false) =>
    apiClient
      .get(`/exams/${examId}/analysis/classes`, { params: anonymous ? { anonymous: 1 } : {} })
      .then((r) => r.data.data),

  getStudentExam: (examId, studentId) =>
    apiClient.get(`/exams/${examId}/analysis/students/${studentId}`).then((r) => r.data.data),

  getStudentTrend: (studentId) =>
    apiClient.get(`/students/${studentId}/trend`).then((r) => r.data.data),

  saveStudentTarget: (studentId, payload) =>
    apiClient.put(`/students/${studentId}/target`, payload).then((r) => r.data.data),

  saveOpenEndedScores: (resultId, scores) =>
    apiClient.put(`/results/${resultId}/open-ended`, { scores }).then((r) => r.data.data),

  getCombinedReport: (examIds) =>
    apiClient
      .get('/analysis/combined', { params: { exam_ids: examIds.join(',') } })
      .then((r) => r.data.data),
}
