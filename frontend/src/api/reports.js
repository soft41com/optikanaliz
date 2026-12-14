import apiClient from './client'

async function triggerBlobDownload(url, params, filename) {
  const res = await apiClient.get(url, { params, responseType: 'blob' })
  const blobUrl = URL.createObjectURL(res.data)
  const link = document.createElement('a')
  link.href = blobUrl
  link.download = filename
  link.click()
  URL.revokeObjectURL(blobUrl)
}

export const reportsApi = {
  downloadExcel: (examId) =>
    triggerBlobDownload(`/exams/${examId}/export/excel`, {}, `sinav_${examId}_analiz.xlsx`),

  downloadStudentPdf: (examId, studentId) =>
    triggerBlobDownload(`/exams/${examId}/export/pdf`, { student_id: studentId }, `karne_sinav${examId}_ogr${studentId}.pdf`),

  downloadBulkZip: (examId) =>
    triggerBlobDownload(`/exams/${examId}/export/pdf`, {}, `sinav_${examId}_karneler.zip`),

  downloadClassListPdf: (examId, anonymous = false) =>
    triggerBlobDownload(
      `/exams/${examId}/export/pdf`,
      { mode: 'class_list', ...(anonymous ? { anonymous: 1 } : {}) },
      `sinav_${examId}_sonuc_listesi.pdf`
    ),
}
