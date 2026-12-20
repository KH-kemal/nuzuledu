import { useSearchParams } from 'react-router'
import { useEffect, useState } from 'react'
import { CalendarDays, Megaphone, Pin, UserCheck } from 'lucide-react'
import { api, errorMessage } from '../../lib/api'
import type { ClassSummary, Resource } from '../identity/types'
import { AcademicEditor } from './AcademicEditor'
import { History, Recap, Roster } from './Roster'
import { display, labels, loadPages, type Entry, type Kind, type Page } from './model'
import '../learning/learning.css'
import './academic.css'

const states = { draft:'Draf', published:'Terbit', cancelled:'Dibatalkan', scheduled:'Terjadwal', open:'Dibuka', closed:'Selesai' }
const icons = { schedules: CalendarDays, announcements: Megaphone, attendance: UserCheck }

export function AcademicPage({ kind, admin=false }: { kind: Kind; admin?: boolean }) {
  const [page, setPage] = useState<Page<Entry>>()
  const [classes, setClasses] = useState<ClassSummary[]>([])
  const [schedules, setSchedules] = useState<Entry[]>([])
  const [editor, edit] = useState<Entry | 'new'>()
  const [params] = useSearchParams()
  const [opened, open] = useState<number | undefined>(() => Number(params.get('task')) || undefined)
  const [history, showHistory] = useState<number>()
  const [revision, refresh] = useState(0)
  const [busy, setBusy] = useState(false)
  const [error, fail] = useState('')
  const [message, notify] = useState('')
  const sessions = kind === 'attendance'
  const Icon = icons[kind]
  useEffect(() => {
    const controller = new AbortController()
    const signal = controller.signal
    Promise.all([
      loadPages<Entry>('/academic/' + kind, signal),
      admin ? api<Resource<ClassSummary[]>>('/admin/classes', {signal}) : undefined,
      admin && sessions ? loadPages<Entry>('/academic/schedules', signal) : undefined,
    ]).then(([result, groups, agenda]) => {
      if (!signal.aborted) {
        setPage(result)
        setClasses(groups?.data ?? [])
        setSchedules(agenda?.items ?? [])
      }
    }).catch(e => { if (!signal.aborted) fail(errorMessage(e)) })
    return () => controller.abort()
  }, [kind, admin, sessions, revision])

  function reload() {
    setPage(undefined)
    fail('')
    refresh(n => n+1)
  }

  async function change(path: string, success: string, body?: object, method='POST') {
    if (busy) return
    setBusy(true)
    fail('')
    notify('')
    try {
      await api(path, { method, body })
      edit(undefined)
      notify(success)
      reload()
    } catch (e) { fail(errorMessage(e)) }
    finally { setBusy(false) }
  }

  function actions(entry: Entry) {
    const id = entry.id
    return <div className="lesson-row">
      {sessions && ['open','closed'].includes(entry.status) &&
        <button aria-expanded={opened === id} onClick={() => open(opened === id ? undefined : id)}>
          {admin ? 'Lihat peserta' : 'Presensi saya'}
        </button>}
      {admin && <>
        {!sessions && <button onClick={() => { edit(entry); notify(''); fail('') }}>Edit</button>}
        {sessions && entry.status === 'scheduled' &&
          <button disabled={busy} onClick={() => change('/admin/attendance/' + id + '/open','Sesi dibuka.')}>Buka sekarang</button>}
        {sessions && entry.status === 'open' && <button disabled={busy} onClick={() => {
          if (window.confirm('Tutup sesi dan catat alfa untuk peserta tanpa hasil?')) void change('/admin/attendance/' + id + '/close','Sesi ditutup.')
        }}>Tutup sesi</button>}
        <button aria-expanded={history === id} onClick={() => showHistory(history === id ? undefined : id)}>Riwayat</button>
        {entry.status !== 'closed' && <button disabled={busy} onClick={() => {
          if (window.confirm('Arsipkan ' + entry.title + ' dan batalkan sesi terkait yang belum final?')) {
            void change('/admin/academic/' + id,'Data diarsipkan.',undefined,'DELETE')
          }
        }}>Arsipkan</button>}
      </>}
    </div>
  }

  return <div className="learning operations form-stack">
    <header className="lesson-row">
      <h1>{labels[kind]}</h1>
      {!editor && <button onClick={() => { notify(''); reload() }} disabled={busy}>Muat ulang</button>}
      {admin && page && !editor && <button className="button" onClick={() => { edit('new'); notify(''); fail('') }}>Tambah {labels[kind]}</button>}
    </header>
    {message && <p role="status">{message}</p>}
    {error && <p role="alert">{error} {!editor && <button onClick={reload}>Coba lagi</button>}</p>}
    {!page && !error && <p role="status">Memuat data…</p>}
    {editor ? <AcademicEditor entry={editor === 'new' ? undefined : editor} groups={classes} schedules={schedules}
      change={change} busy={busy} kind={kind} cancel={() => { edit(undefined); fail('') }} /> : page && <>
      {sessions && !admin && <Recap summary={page.summary ?? {}} />}
      {!page.items.length && <div className="identity-card operations-empty"><Icon aria-hidden="true" />
        <p>Belum ada {labels[kind].toLowerCase()} yang tersedia.</p></div>}
      {page.items.map(entry => <article className="identity-card form-stack" key={entry.id} ref={node=>{if(node && String(entry.id)===params.get('task')) node.scrollIntoView()}}>
        <div className="lesson-row">
          <span className="operations-icon"><Icon size={20} aria-hidden="true" /></span>
          <h2>{entry.title}</h2>
          {entry.reminder && <small>Segera dimulai</small>}
          {entry.pinned && <small><Pin size={15} aria-hidden="true" /> Disematkan</small>}
          {entry.priority === 'important' && <small>Penting</small>}
          <small>{states[entry.status]}</small>
        </div>
        {entry.start_at && <p>{display(entry.start_at)} – {display(entry.end_at)}</p>}
        {entry.cutoff_at && <p>Batas tepat waktu · {display(entry.cutoff_at)}</p>}
        {entry.publish_at && <p>Waktu terbit · {display(entry.publish_at)}</p>}
        {entry.mode && <p>{entry.mode === 'online' ? 'Daring' : 'Tatap muka'} {entry.location && '· ' + entry.location}</p>}
        {entry.body && <p className="lesson-text">{entry.body}</p>}
        {entry.link && entry.status === 'published' && <a href={entry.link} target="_blank" rel="noopener noreferrer">Buka tautan rapat</a>}
        {entry.filename && <a href={'/api/v1/academic/' + entry.id + '/attachment'}>Unduh {entry.filename}</a>}
        {admin && <p className="subtle-text">{entry.class_ids.length ? entry.class_ids.map(id => classes.find(c => c.id === id)?.name ?? 'Kelas diarsipkan').join(', ') : 'Semua kelas'}</p>}
        {(admin || sessions) && actions(entry)}
        {sessions && opened === entry.id && <Roster entry={entry} change={change} busy={busy} admin={admin} />}
        {history === entry.id && <History id={entry.id} />}
      </article>)}
    </>}
  </div>
}
