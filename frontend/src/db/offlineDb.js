import Dexie from 'dexie'

/**
 * Local IndexedDB database (Dexie.js) persisting in-progress and offline OMR batches
 * so scans survive browser refresh and network outages.
 */
export const offlineDb = new Dexie('OptikAnalizOfflineDB')

offlineDb.version(1).stores({
  omrQueue: '++id, examId, status, createdAt',
  cachedTemplates: 'id, updatedAt',
})

export default offlineDb
