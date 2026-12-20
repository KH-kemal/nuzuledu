import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { api, errorMessage } from '../../lib/api'
import './learning.css'

export type Grade = {
  id: number
  submission_id: number
  assignment_id: number
  student_id: number
  title: string
  name: string
  version: number
  score: number | null
  max_score: number
  weight?: number
  feedback: string | null
  revision: boolean
  revision_due_at: string | null
  created_at: string
  published_at: string | null
  grader?: string
  publisher?: string
}

type History = { items: Grade[]; total_assignments: number; more: boolean }

export async function grades(signal: AbortSignal, assignment?: number) {
  const path = '/grades?' + (assignment ? 'assignment_id=' + assignment + '&' : '') + 'page='
  const result = await api<History>(path + 1, { signal })
  for (let page = 2; result.more; page++) {
    const next = await api<History>(path + page, { signal })
    result.items.push(...next.items)
    result.more = next.more
  }
  return result
}

function localTime(value: string) {
  return new Date(value.replace(' ', 'T') + 'Z').toLocaleString('id-ID', {
    timeZone: 'Asia/Jakarta', dateStyle: 'medium', timeStyle: 'short',
  }) + ' WIB'
}

export function GradeRecord({ grade }: { grade: Grade }) {
  return <div className="grade-record">
    <strong>{grade.published_at ? 'Terbit' : 'Draf privat'} · {grade.revision ? 'Perlu revisi' : 'Dinilai'}</strong>
    {grade.score !== null && <p>Skor {grade.score} / {grade.max_score}</p>}
    {grade.feedback && <p className="lesson-text">{grade.feedback}</p>}
    {grade.revision && <p>{grade.revision_due_at ? 'Tenggat revisi ' + localTime(grade.revision_due_at) : 'Revisi tanpa batas waktu'}</p>}
    {grade.grader && <small>Disusun oleh {grade.grader} · {localTime(grade.created_at)}</small>}
    {grade.published_at && <small>Terbit {localTime(grade.published_at)} {grade.publisher && 'oleh ' + grade.publisher}</small>}
  </div>
}

export function GradeEditor({ submission, max, latest, reload }: {
  submission: number; max: number; latest?: Grade; reload: () => void
}) {
  const [revision, setRevision] = useState(latest?.revision ?? false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  async function send(path: string, message: string, body?: object) {
    if (busy) return
    setBusy(true)
    setError('')
    setNotice('')
    try {
      await api(path, { method: 'POST', body })
      setNotice(message)
      reload()
    } catch (e) {
      setError(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    const due = data.get('due')
    void send('/admin/submissions/' + submission + '/grade', 'Draf tersimpan.', {
      score: data.get('score') === '' ? null : Number(data.get('score')),
      feedback: data.get('feedback'), revision,
      revision_due_at: due ? due + ':00+07:00' : null,
    })
  }

  return <div className="identity-card form-stack">
    <h3>Penilaian</h3>
    <form className="form-stack" onSubmit={save}>
      <label>Skor (maks. {max})<input type="number" name="score" min="0" max={max} step="0.01"
        defaultValue={latest?.score ?? ''} required={!revision} /></label>
      <label>Umpan balik<textarea name="feedback" rows={3} maxLength={5000}
        defaultValue={latest?.feedback ?? ''} required={revision} /></label>
      <label><input type="checkbox" checked={revision} onChange={e => setRevision(e.target.checked)} />Minta revisi</label>
      {revision && <label>Tenggat revisi (WIB, opsional)<input name="due" type="datetime-local"
        defaultValue={latest?.revision_due_at ? new Date(Date.parse(latest.revision_due_at.replace(' ', 'T') + 'Z') + 25200000).toISOString().slice(0,16) : ''} /></label>}
      <button className="button secondary" disabled={busy}>Simpan draf</button>
    </form>
    {latest && !latest.published_at && <button className="button" disabled={busy} onClick={() => {
      if (window.confirm('Terbitkan draf tersimpan untuk siswa? Perubahan yang belum disimpan tidak disertakan.')) {
        void send('/admin/grades/' + latest.id + '/publish', 'Penilaian diterbitkan.')
      }
    }}>Terbitkan draf tersimpan</button>}
    {error && <p role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
  </div>
}

export function summarize(items: Grade[]) {
  const scores = new Map<string, Grade>()
  for (const g of items) {
    const key = g.assignment_id + '/' + g.student_id
    if (g.published_at && g.score !== null && !scores.has(key)) scores.set(key, g)
  }
  const values = Array.from(scores.values())
  const sum = values.reduce((total, g) => total + 100 * Number(g.score) / g.max_score * (g.weight ?? 1), 0)
  const weights = values.reduce((total,g)=>total+(g.weight ?? 1),0)
  return { values, average: weights ? (sum / weights).toFixed(2) : '—' }
}

export function GradesPage({ admin = false }: { admin?: boolean }) {
  const [data, setData] = useState<History>()
  const [error, setError] = useState('')
  const [attempt, retry] = useState(0)
  const [filter, setFilter] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    grades(controller.signal).then(result => {
      if (!controller.signal.aborted) setData(result)
    }).catch(e => { if (!controller.signal.aborted) setError(errorMessage(e)) })
    return () => controller.abort()
  }, [attempt])
  if (error) return <p role="alert">{error} <button className="button" onClick={() => { setError(''); retry(n => n+1) }}>Coba lagi</button></p>
  if (!data) return <p role="status">Memuat nilai…</p>
  const items = data.items.filter(g => !filter || String(g.assignment_id) === filter)
  const { values, average } = summarize(items)
  const tasks = new Map(data.items.map(g => [g.assignment_id, g.title]))
  const base = admin ? '/admin' : '/student'
  return <div className="learning form-stack">
    <div className="lesson-row"><h1>Nilai</h1><Link className="button" to={base + '/assignments'}>{admin ? 'Periksa tugas' : 'Buka tugas'}</Link></div>
    {admin && <label>Filter tugas<select value={filter} onChange={e => setFilter(e.target.value)}>
      <option value="">Semua tugas</option>
      {Array.from(tasks, ([id, title]) => <option key={id} value={id}>{title}</option>)}
    </select></label>}
    <section className="lesson-note form-stack">
      <h2>Rata-rata nilai terbit · {average}</h2>
      <p>{admin ? values.length + ' pasangan siswa dan tugas dinilai' : values.length + ' dari ' + data.total_assignments + ' tugas dinilai'} · Skala 100</p>
      {!admin && values.map(g => <label key={g.id}>{g.title} · {g.score} / {g.max_score}
        <progress value={g.score ?? 0} max={g.max_score} /></label>)}
    </section>
    <h2>Riwayat penilaian</h2>
    {!items.length && <p className="identity-card">Belum ada {admin ? 'penilaian' : 'nilai yang diterbitkan'}.</p>}
    {items.map(g => <article className="identity-card form-stack" key={g.id}>
      <h3>{g.title} · Versi {g.version}</h3>
      {admin && <strong>{g.name}</strong>}
      <GradeRecord grade={g} />
      <Link to={base + '/assignments?task=' + g.assignment_id}>Lihat pekerjaan</Link>
    </article>)}
  </div>
}

