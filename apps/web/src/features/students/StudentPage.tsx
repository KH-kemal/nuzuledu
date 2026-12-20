import { useState, type FormEvent } from 'react'
import { ArrowLeft } from 'lucide-react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { api, errorMessage } from '../../lib/api'
import { ConfirmDialog } from '../../lib/ConfirmDialog'
import { useResource } from '../../lib/useResource'
import type { ClassSummary, Resource } from '../identity/types'
import type { StudentDetail } from './types'

const actions: Record<string, string> = {
  created: 'Akun dibuat',
  updated: 'Data siswa diperbarui',
  activated: 'Akun diaktifkan',
  deactivated: 'Akun dinonaktifkan',
  archived: 'Akun diarsipkan',
  profile_updated: 'Profil diperbarui',
  avatar_updated: 'Foto profil diperbarui',
  avatar_removed: 'Foto profil dihapus',
  password_changed: 'Password diubah',
  password_reset: 'Password diatur ulang',
  reset_requested: 'Tautan reset diminta',
}
const dates = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta' })

export function ExistingStudentPage() {
  const { id } = useParams()
  const student = useResource<Resource<StudentDetail>>('/admin/students/' + id)
  if (student.data.status === 'loading') return <p role="status">Memuat siswa…</p>
  if (student.data.status === 'error') return (
    <section className="identity-card form-stack">
      <Link to="/admin/students">Kembali ke daftar siswa</Link>
      <p role="alert" className="form-error">{student.data.message}</p>
      <button className="button" onClick={student.reload}>Coba lagi</button>
    </section>
  )
  return <StudentPage key={student.data.value.data.id} student={student.data.value.data} />
}

export function StudentPage({ student }: { student?: StudentDetail }) {
  const navigate = useNavigate()
  const location = useLocation()
  const classes = useResource<Resource<ClassSummary[]>>('/admin/classes')
  const [current, setCurrent] = useState(student)
  const [draftClasses, setDraftClasses] = useState(student?.classes.map(({ id }) => id) ?? [])
  const [notice, setNotice] = useState<{ error: boolean; text: string } | undefined>(
    typeof location.state?.notice === 'string' ? { error: false, text: location.state.notice } : undefined,
  )
  const [pending, setPending] = useState('')
  const [archive, setArchive] = useState(false)
  const selectedId = current?.id

  async function perform(action: string, work: () => Promise<void>) {
    if (pending) return
    setNotice(undefined)
    setPending(action)
    try {
      await work()
    } catch (error) {
      setArchive(false)
      setNotice({ error: true, text: errorMessage(error) })
    } finally {
      setPending('')
    }
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    const body = {
      name: form.get('name'), email: form.get('email'), student_number: form.get('student_number') || null,
      bio: form.get('bio') || null, class_ids: draftClasses,
      ...(selectedId && { active: form.has('active') }),
    }
    void perform('save', async () => {
      const result = await api<Resource<StudentDetail> & { invitation_queued?: boolean }>(
        selectedId ? '/admin/students/' + selectedId : '/admin/students',
        { method: selectedId ? 'PATCH' : 'POST', body },
      )
      if (!selectedId) {
        const notice = result.invitation_queued
          ? 'Akun dibuat. Tautan pengaturan password masuk ke antrean email.'
          : 'Akun dibuat. Gunakan Kirim tautan reset untuk mencoba pengiriman lagi.'
        navigate('/admin/students/' + result.data.id, { replace: true, state: { notice } })
      } else {
        setCurrent(result.data)
        setNotice({ error: false, text: 'Data siswa disimpan.' })
      }
    })
  }

  return (
    <>
      <Link className="back-link" to="/admin/students"><ArrowLeft size={18} aria-hidden="true" /> Daftar siswa</Link>
      <header className="page-heading"><h1>{current?.name ?? 'Tambah siswa'}</h1>
        <p>{current ? 'Ubah informasi, kelas, dan akses akun siswa.' : 'Akun baru menggunakan tautan pengaturan password melalui email.'}</p></header>
      {notice && <p role={notice.error ? 'alert' : 'status'} className={notice.error ? 'form-error field-notice' : 'form-success field-notice'}>{notice.text}</p>}
      <div className="identity-grid">
        <section className="identity-card form-stack" aria-labelledby="student-info">
          <h2 id="student-info">Informasi siswa</h2>
          <form className="form-stack" onSubmit={save}>
            <label>Nama lengkap <input name="name" defaultValue={current?.name} maxLength={120} required /></label>
            <label>Email <input type="email" name="email" defaultValue={current?.email} maxLength={254} required /></label>
            <label>Nomor siswa <input name="student_number" defaultValue={current?.student_number ?? ''} maxLength={40} /></label>
            <label>Bio <textarea name="bio" defaultValue={current?.bio ?? ''} maxLength={500} rows={3} /></label>
            <fieldset className="class-options">
              <legend>Kelas opsional</legend>
              {classes.data.status === 'loading' && <p role="status">Memuat kelas…</p>}
              {classes.data.status === 'error' && <div className="form-stack">
                <p role="alert" className="form-error">{classes.data.message}</p>
                <button type="button" className="button secondary" onClick={classes.reload}>Muat kelas lagi</button>
              </div>}
              {classes.data.status === 'ready' && classes.data.value.data.length === 0 && <p className="subtle-text">Belum ada kelas.</p>}
              {classes.data.status === 'ready' && classes.data.value.data.map((item) => (
                <label className="check-label" key={item.id}>
                  <input type="checkbox" checked={draftClasses.includes(item.id)} onChange={(event) =>
                    setDraftClasses((current) => event.target.checked ? [...current, item.id] : current.filter((id) => id !== item.id))} />
                  {item.name}
                </label>
              ))}
            </fieldset>
            {current && <label className="check-label"><input type="checkbox" name="active" defaultChecked={current.active} /> Akun aktif</label>}
            <button className="button" disabled={pending !== '' || classes.data.status !== 'ready'}>
              {pending === 'save' ? 'Menyimpan…' : selectedId ? 'Simpan perubahan' : 'Buat akun'}
            </button>
          </form>
        </section>
        {current && <div className="form-stack">
          <section className="identity-card form-stack" aria-labelledby="student-access">
            <h2 id="student-access">Akses akun</h2>
            <p className="subtle-text">{current.active ? 'Akun dapat digunakan untuk masuk.' : 'Akun nonaktif. Aktifkan kembali untuk mengirim tautan reset.'}</p>
            <button className="button secondary" disabled={pending !== '' || !current.active}
              onClick={() => void perform('reset', async () => {
                await api('/admin/students/' + selectedId + '/password-reset', { method: 'POST' })
                setNotice({ error: false, text: 'Permintaan reset masuk ke antrean email.' })
              })}>Kirim tautan reset</button>
            <button className="button danger" disabled={pending !== ''} onClick={() => setArchive(true)}>Arsipkan siswa</button>
          </section>
          <section className="identity-card form-stack" aria-labelledby="student-history">
            <h2 id="student-history">Riwayat akun</h2>
            {current.history.length === 0 ? <p className="subtle-text">Belum ada perubahan akun.</p> :
              <ul className="account-history">{current.history.map((entry, index) => (
                <li key={entry.at + '|' + index}>
                  <strong>{actions[entry.action] ?? 'Akun diperbarui'}</strong>
                  <span className="subtle-text">
                    <time dateTime={entry.at}>{dates.format(new Date(entry.at))} WIB</time>
                    {entry.actor_name ? ' · ' + entry.actor_name : ''}
                  </span>
                </li>
              ))}</ul>}
          </section>
        </div>}
      </div>
      {archive && <ConfirmDialog title="Arsipkan siswa" message={'Akun ' + current?.name + ' akan dinonaktifkan dan riwayat akunnya tetap tersimpan.'}
        busy={pending === 'archive'} onClose={() => setArchive(false)} onConfirm={() => void perform('archive', async () => {
          await api('/admin/students/' + selectedId, { method: 'DELETE' })
          navigate('/admin/students')
        })} />}
    </>
  )
}
