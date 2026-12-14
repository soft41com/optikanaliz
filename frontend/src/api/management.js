import apiClient from './client'

export const managementApi = {
  // Schools
  listSchools: () => apiClient.get('/schools').then((r) => r.data.data),
  createSchool: (payload) => apiClient.post('/schools', payload).then((r) => r.data.data),
  updateSchool: (id, payload) => apiClient.put(`/schools/${id}`, payload).then((r) => r.data.data),
  addSchoolPrincipal: (schoolId, payload) =>
    apiClient.post(`/schools/${schoolId}/principals`, payload).then((r) => r.data.data),

  // Academic Years
  listAcademicYears: () => apiClient.get('/academic-years').then((r) => r.data.data),
  createAcademicYear: (payload) => apiClient.post('/academic-years', payload).then((r) => r.data.data),
  setCurrentYear: (id) => apiClient.post(`/academic-years/${id}/set-current`).then((r) => r.data.data),
  promoteYear: (payload) => apiClient.post('/academic-years/promote', payload).then((r) => r.data.data),

  // Classes
  listClasses: (params = {}) => apiClient.get('/classes', { params }).then((r) => r.data.data),
  createClass: (payload) => apiClient.post('/classes', payload).then((r) => r.data.data),
  updateClass: (id, payload) => apiClient.put(`/classes/${id}`, payload).then((r) => r.data.data),
  syncClassTeachers: (classId, payload) =>
    apiClient.put(`/classes/${classId}/teachers`, payload).then((r) => r.data.data),
  deleteClass: (id) => apiClient.delete(`/classes/${id}`).then((r) => r.data.data),

  // Subjects
  listSubjects: () => apiClient.get('/subjects').then((r) => r.data.data),
  createSubject: (payload) => apiClient.post('/subjects', payload).then((r) => r.data.data),
  updateSubject: (id, payload) => apiClient.put(`/subjects/${id}`, payload).then((r) => r.data.data),
  deleteSubject: (id) => apiClient.delete(`/subjects/${id}`).then((r) => r.data.data),

  // Teachers
  listTeachers: () => apiClient.get('/teachers').then((r) => r.data.data),
  createTeacher: (payload) => apiClient.post('/teachers', payload).then((r) => r.data.data),
  toggleTeacher: (id) => apiClient.patch(`/teachers/${id}/toggle`).then((r) => r.data.data),
  syncTeacherClasses: (teacherId, payload) =>
    apiClient.put(`/teachers/${teacherId}/classes`, payload).then((r) => r.data.data),
  assignTeacher: (payload) => apiClient.post('/teachers/assignments', payload).then((r) => r.data.data),
  removeAssignment: (id) => apiClient.delete(`/teachers/assignments/${id}`).then((r) => r.data.data),

  // Parents & Multi-Student Links
  listParents: () => apiClient.get('/parents').then((r) => r.data.data),
  lookupParentByPhone: (phone) =>
    apiClient.get('/parents/lookup', { params: { phone } }).then((r) => r.data.data),
  createParent: (payload) => apiClient.post('/parents', payload).then((r) => r.data.data),
  toggleParent: (id) => apiClient.patch(`/parents/${id}/toggle`).then((r) => r.data.data),
  linkParentStudent: (payload) => apiClient.post('/parents/links', payload).then((r) => r.data.data),
  unlinkParentStudent: (linkId) => apiClient.delete(`/parents/links/${linkId}`).then((r) => r.data.data),

  // Students
  listStudents: (params = {}) => apiClient.get('/students', { params }).then((r) => r.data),
  createStudent: (payload) => apiClient.post('/students', payload).then((r) => r.data.data),
  updateStudent: (id, payload) => apiClient.put(`/students/${id}`, payload).then((r) => r.data.data),
  createStudentAccount: (id, payload) =>
    apiClient.post(`/students/${id}/account`, payload).then((r) => r.data.data),
  attachStudentParent: (studentId, payload) =>
    apiClient.post(`/students/${studentId}/parents`, payload).then((r) => r.data.data),
  deleteStudent: (id) => apiClient.delete(`/students/${id}`).then((r) => r.data.data),

  // Outcomes (Static official curriculum catalog: LGS, TYT, AYT, KPSS)
  listOutcomes: (params = {}) => apiClient.get('/outcomes', { params }).then((r) => r.data.data),
  getOutcomesCatalog: (params = {}) => apiClient.get('/outcomes', { params }).then((r) => r.data),

  // Excel Import
  downloadTemplate: async (type) => {
    const res = await apiClient.get('/import/template', {
      params: { type },
      responseType: 'blob',
    })
    const url = URL.createObjectURL(res.data)
    const link = document.createElement('a')
    link.href = url
    link.download = `optikanaliz_${type}_sablon.xlsx`
    link.click()
    URL.revokeObjectURL(url)
  },
  previewImport: (type, file) => {
    const fd = new FormData()
    fd.append('type', type)
    fd.append('file', file)
    return apiClient
      .post(`/import/preview?type=${encodeURIComponent(type)}`, fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      .then((r) => r.data.data)
  },
  commitImport: (type, rows) =>
    apiClient.post('/import/commit', { type, rows }).then((r) => r.data.data),
}
