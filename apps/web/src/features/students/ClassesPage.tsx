import { useState, type FormEvent } from 'react'
import { api, errorMessage } from '../../lib/api'
import { ConfirmDialog } from '../../lib/ConfirmDialog'
import { useResource } from '../../lib/useResource'
import type { ClassSummary, Resource } from '../identity/types'

export function ClassesPage() {
  const { data, reload } = useResource<Resource<ClassSummary[]>>('/admin/classes')
  const [editing, setEditing] = useState<ClassSummary>()
  const [archive, setArchive] = useState<ClassSummary>()
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState<{ text: string; error: boolean }>()

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return
    const form = event.currentTarget
    const name = new FormData(form).get('name')
    setBusy(true)
    setMessage(undefined)
    try {
      await api(editing ? '/admin/classes/' + editing.id : '/admin/classes', { method: editing ? 'PATCH' : 'POST', body: { name } })
      setMessage({ error: false, text: editing ? 'Nama kelas diperbarui.' : 'Kelas dibuat.' })
      setEditing(undefined)
      form.reset()
      reload()
    } catch (error) {
      setMessage({ error: true, text: errorMessage(error) })
    } finally {
      setBusy(false)
    }
  }

  async function confirmArchive() {
    if (!archive || busy) return
    setBusy(true)
    setMessage(undefined)
    try {
      await api('/admin/classes/' + archive.id, { method: 'DELETE' })
      if (editing?.id === archive.id) setEditing(undefined)
      setMessage({ error: false, text: 'Kelas diarsipkan.' })
      reload()
    } catch (error) {
      setMessage({ error: true, text: errorMessage(error) })
    } finally {
      setBusy(false)
      setArchive(undefined)
    }
  }

  return (
    <>
      <header className="page-heading"><h1>Kelas</h1><p>Kelompokkan siswa sesuai kebutuhan.</p></header>
      {message && <p role={message.error ? 'alert' : 'status'} className={message.error ? 'form-error field-notice' : 'form-success field-notice'}>{message.text}</p>}
      <div className="identity-grid">
        <section className="identity-card form-stack" aria-labelledby="classes-heading">
          <h2 id="classes-heading">Daftar kelas</h2>
          {data.status === 'loading' && <p role="status">Memuat kelas…</p>}
          {data.status === 'error' && <><p role="alert" className="form-error">{data.message}</p><button className="button" onClick={reload}>Coba lagi</button></>}
          {data.status === 'ready' && (data.value.data.length === 0
            ? <p className="empty-state">Belum ada kelas.</p>
            : <ul className="class-list">{data.value.data.map((item) => (
              <li key={item.id}><div><strong>{item.name}</strong><p className="subtle-text">{item.students_count ?? 0} siswa</p></div>
                <div className="form-actions">
                  <button className="button secondary small" aria-label={'Ubah kelas ' + item.name} disabled={busy} onClick={() => setEditing(item)}>Ubah</button>
                  {item.students_count === 0 && <button className="button secondary small" aria-label={'Arsipkan kelas ' + item.name}
                    disabled={busy} onClick={() => setArchive(item)}>Arsipkan</button>}
                </div>
              </li>
            ))}</ul>)}
        </section>
        <section className="identity-card form-stack" aria-labelledby="class-form-heading">
          <h2 id="class-form-heading">{editing ? 'Ubah kelas' : 'Tambah kelas'}</h2>
          <form className="form-stack" key={editing?.id ?? 'new'} onSubmit={save}>
            <label>Nama kelas <input name="name" required maxLength={80} defaultValue={editing?.name} /></label>
            <div className="form-actions">
              <button className="button" disabled={busy}>{busy ? 'Memproses…' : editing ? 'Simpan perubahan' : 'Buat kelas'}</button>
              {editing && <button type="button" className="button secondary" disabled={busy} onClick={() => setEditing(undefined)}>Batal ubah</button>}
            </div>
          </form>
        </section>
      </div>
      {archive && <ConfirmDialog title="Arsipkan kelas" message={'Kelas ' + archive.name + ' tidak akan tersedia untuk penempatan siswa baru.'}
        busy={busy} onConfirm={() => void confirmArchive()} onClose={() => setArchive(undefined)} />}
    </>
  )
}
