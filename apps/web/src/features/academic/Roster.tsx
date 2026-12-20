import { useEffect, useState } from 'react'
import { errorMessage } from '../../lib/api'
import { AttachmentField } from './AcademicEditor'
import { attendance, display, formBody, loadPages, type Audit, type Change, type Entry, type RecordRow, type Summary } from './model'

export function Recap({ summary }: { summary: Summary }) {
  const { percent, total, present } = attendance(summary)
  return <section className="lesson-note form-stack">
    <h2>Kehadiran · {percent}</h2>
    <p>{present} dari {total} sesi final · {summary.terlambat ?? 0} terlambat</p>
    <p>Izin {summary.izin ?? 0} · Sakit {summary.sakit ?? 0} · Alfa {summary.alfa ?? 0}</p>
  </section>
}

function useRows<T>(path: string) {
  const [rows, setRows] = useState<T[]>()
  const [error, fail] = useState('')
  const [attempt, retry] = useState(0)
  useEffect(() => {
    const c = new AbortController()
    loadPages<T>(path, c.signal).then(data => {
      if (!c.signal.aborted) setRows(data.items)
    }).catch(e => { if (!c.signal.aborted) fail(errorMessage(e)) })
    return () => c.abort()
  }, [path, attempt])
  const state = error ? <p role="alert">{error} <button onClick={() => { fail(''); retry(n => n+1) }}>Coba lagi</button></p>
    : !rows ? <p role="status">Memuat…</p> : null
  return { rows, state }
}

export function History({ id }: { id: number }) {
  const { rows, state } = useRows<Audit>('/admin/academic/' + id + '/history')
  return <section className="form-stack">
    <h3>Riwayat perubahan</h3>
    {state}
    {rows?.map(({id, name, action, detail, created_at, record_id}) => <div key={id} className="grade-record">
      <strong>{name ?? 'Sistem'} · {action} {record_id && '· Catatan #' + record_id}</strong>
      <small>{display(created_at)}</small>
      {detail.title && <p>{detail.title} · {detail.status}</p>}
      {detail.start_at && detail.end_at && <p>{display(detail.start_at)} – {display(detail.end_at)} · {detail.location}</p>}
      {detail.publish_at && <p>{display(detail.publish_at)} · {detail.priority}</p>}
      {detail.body && <p className="lesson-text">{detail.body}</p>}
      {detail.after && <p>{detail.before ?? 'Belum tercatat'} → {detail.after}</p>}
      {detail.note && <p>{detail.note}</p>}
      {detail.alfa !== undefined && <p>Alfa saat penutupan · {detail.alfa}</p>}
    </div>)}
  </section>
}

function Review({ row, change, busy }: { row: RecordRow; change: Change; busy: boolean }) {
  const path = '/admin/attendance/records/' + row.id
  if (row.decision === 'pending') return <div className="lesson-row">
    <button disabled={busy} onClick={() => change(path, 'Permohonan disetujui.', {action:'approve'}, 'PATCH')}>Setujui</button>
    <button disabled={busy} onClick={() => {
      if (window.confirm('Tolak permohonan ' + row.name + '?')) change(path, 'Permohonan ditolak.', {action:'reject'}, 'PATCH')
    }}>Tolak</button>
  </div>
  return <details><summary>Koreksi presensi</summary>
    <form className="form-stack" onSubmit={e => {
      e.preventDefault()
      const data = new FormData(e.currentTarget)
      change(path, 'Koreksi disimpan.', {action:'correct', result:data.get('result'), note:data.get('note')}, 'PATCH')
    }}>
      <label>Hasil<select name="result" defaultValue={row.result ?? 'hadir'}>
        {['hadir','terlambat','izin','sakit','alfa'].map(result => <option key={result}>{result}</option>)}
      </select></label>
      <label>Alasan koreksi<input required maxLength={1000} name="note" /></label>
      <button disabled={busy}>Simpan koreksi</button>
    </form>
  </details>
}

export function Roster({ entry, admin, busy, change }: { entry: Entry; admin: boolean; busy: boolean; change: Change }) {
  const { rows, state } = useRows<RecordRow>('/attendance/' + entry.id + '/records')
  const path = '/student/attendance/' + entry.id
  const decisions = { pending:'Menunggu persetujuan', approved:'Disetujui', rejected:'Ditolak' }
  if (!rows) return state
  if (!rows.length) return <p>Belum ada peserta.</p>
  return <div className="form-stack">
    {admin && <h3>Rekap · {rows.length} peserta</h3>}
    {rows.map(row => <section key={row.id} className="lesson-note form-stack">
      <strong>{row.name} · {row.result ?? 'Belum tercatat'} {admin && '· #' + row.id}</strong>
      {row.checked_at && <p>Waktu presensi · {display(row.checked_at)}</p>}
      {row.decision && <p>Permohonan {row.reason} · {decisions[row.decision]}</p>}
      {row.note && <p>{row.note}</p>}
      {row.filename && <a href={'/api/v1/attendance/records/' + row.id + '/proof'}>Unduh bukti {row.filename}</a>}
      {row.review_note && <p>Catatan guru · {row.review_note}</p>}
      {admin && <Review row={row} change={change} busy={busy} />}
      {!admin && !row.result && row.decision !== 'pending' && entry.status === 'open' && <>
        <button className="button" disabled={busy} onClick={() => change(path + '/check-in','Presensi tercatat.')}>Catat kehadiran</button>
        {!row.decision && <details><summary>Ajukan izin atau sakit</summary>
          <form className="form-stack" onSubmit={e => {
            e.preventDefault()
            change(path + '/requests','Permohonan terkirim.',formBody(e.currentTarget))
          }}>
            <label>Jenis permohonan<select name="reason"><option value="izin">Izin</option><option value="sakit">Sakit</option></select></label>
            <label>Alasan<textarea name="note" required maxLength={1000} /></label>
            <AttachmentField />
            <button disabled={busy}>Kirim permohonan</button>
          </form>
        </details>}
      </>}
    </section>)}
  </div>
}
