import { api } from '../../lib/api'

export const labels = { schedules: 'Jadwal', attendance: 'Presensi', announcements: 'Pengumuman' }
export type Kind = keyof typeof labels
export type Entry = {
  id: number; title: string; body: string | null; version: number; class_ids: number[]
  status: 'draft' | 'published' | 'cancelled' | 'scheduled' | 'open' | 'closed'
  start_at: string; end_at: string; cutoff_at: string | null; schedule_id: number | null
  location: string | null; mode: string; link: string | null; publish_at: string
  pinned: boolean; priority: string; filename: string | null; reminder: boolean
}
export type RecordRow = {
  id: number; name: string; result: string | null; checked_at: string | null
  reason: string | null; note: string | null; filename: string | null; review_note: string | null
  decision: 'pending' | 'approved' | 'rejected' | null
}
export type Audit = {
  id: number; name: string | null; action: string; created_at: string; record_id: number | null
  detail: Partial<Entry> & {before?: string; after?: string; note?: string; alfa?: number}
}
export type Summary = Partial<Record<'hadir'|'terlambat'|'alfa'|'izin'|'sakit', number>>
export type Page<T> = { items: T[]; more: boolean; summary?: Summary }
export type Change = (path: string, message: string, body?: object, method?: string) => void

export async function loadPages<T>(path: string, signal: AbortSignal) {
  const result = await api<Page<T>>(path + '?page=1', { signal })
  for (let page = 2; result.more; page++) {
    const next = await api<Page<T>>(path + '?page=' + page, { signal })
    result.items.push(...next.items)
    result.more = next.more
  }
  return result
}

export function wib(value?: string | null) {
  if (!value) return ''
  const utc = Date.parse(value.replace(' ', 'T') + 'Z')
  return new Date(utc + 7 * 3600000).toISOString().slice(0,16)
}

export function display(value: string) {
  return wib(value).replace('T', ' ') + ' WIB'
}

export function attendance(summary: Summary) {
  const present = (summary.hadir ?? 0) + (summary.terlambat ?? 0)
  const total = present + (summary.alfa ?? 0) + (summary.izin ?? 0) + (summary.sakit ?? 0)
  return { present, total, percent: total ? Math.round(100 * present / total) + '%' : '—' }
}

export function formBody(form: HTMLFormElement) {
  const data = new FormData(form)
  for (const key of ['start_at','end_at','cutoff_at','publish_at']) {
    if (data.get(key)) data.set(key, data.get(key) + ':00+07:00')
  }
  if (data.has('file') && !(data.get('file') as File).size) data.delete('file')
  return data
}
