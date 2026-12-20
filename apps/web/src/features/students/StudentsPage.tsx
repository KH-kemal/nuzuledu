import type { FormEvent } from 'react'
import { ChevronLeft, ChevronRight, Plus, Search } from 'lucide-react'
import { Link, useSearchParams } from 'react-router'
import { useResource } from '../../lib/useResource'
import type { ClassSummary, Resource } from '../identity/types'
import type { StudentList } from './types'

export function StudentsPage() {
  const [params, setParams] = useSearchParams()
  const { data, reload } = useResource<StudentList>('/admin/students?' + params.toString())
  const classes = useResource<Resource<ClassSummary[]>>('/admin/classes')
  const page = data.status === 'ready' ? data.value.meta : null

  function search(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const filters = new URLSearchParams()
    const form = new FormData(event.currentTarget)
    for (const name of ['q', 'active', 'class_id']) {
      const value = String(form.get(name) ?? '').trim()
      if (value) filters.set(name, value)
    }
    setParams(filters)
  }

  function turnPage(page: number) {
    const next = new URLSearchParams(params)
    next.set('page', String(page))
    setParams(next)
  }

  return (
    <>
      <header className="page-heading page-heading-actions">
        <div><h1>Siswa</h1><p>Kelola akun siswa dan keanggotaan kelas.</p></div>
        <Link to="/admin/students/import">Impor siswa</Link>
        <Link className="button" to="/admin/students/new"><Plus size={18} aria-hidden="true" /> Tambah siswa</Link>
      </header>
      <section className="identity-card form-stack" aria-label="Daftar siswa">
        <form className="form-stack filter-grid" key={params.toString()} onSubmit={search}>
          <label>Cari siswa <input name="q" type="search" maxLength={100} defaultValue={params.get('q') ?? ''} placeholder="Nama, email, atau nomor siswa" /></label>
          <label>Status <select name="active" defaultValue={params.get('active') ?? ''}>
            <option value="">Semua status</option><option value="1">Aktif</option><option value="0">Nonaktif</option>
          </select></label>
          <label>Kelas <select key={classes.data.status} name="class_id" disabled={classes.data.status !== 'ready'} defaultValue={params.get('class_id') ?? ''}>
            <option value="">Semua kelas</option>
            {classes.data.status === 'ready' && classes.data.value.data.map((item) => <option value={item.id} key={item.id}>{item.name}</option>)}
          </select></label>
          <button className="button" type="submit"><Search size={17} aria-hidden="true" /> Terapkan</button>
          {(params.has('q') || params.has('active') || params.has('class_id')) &&
            <button type="button" className="button secondary" onClick={() => setParams({})}>Bersihkan filter</button>}
        </form>
        {classes.data.status === 'error' && <div className="form-actions"><p role="alert" className="form-error">{classes.data.message}</p>
          <button className="button secondary" onClick={classes.reload}>Muat kelas lagi</button></div>}
        {data.status === 'loading' && <p role="status">Memuat siswa…</p>}
        {data.status === 'error' && <div className="form-actions"><p role="alert" className="form-error">{data.message}</p>
          <button className="button secondary" onClick={reload}>Coba lagi</button></div>}
        {data.status === 'ready' && data.value.data.length === 0 && <p role="status" className="empty-state">
          Belum ada siswa untuk ditampilkan.
        </p>}
        {data.status === 'ready' && data.value.data.length > 0 && <div className="table-scroll">
          <table className="account-table">
            <caption className="visually-hidden">Daftar siswa</caption>
            <thead><tr><th scope="col">Nama</th><th scope="col">Nomor siswa</th><th scope="col">Kelas</th><th scope="col">Status</th></tr></thead>
            <tbody>{data.value.data.map((student) => (
              <tr key={student.id}>
                <td><Link to={'/admin/students/' + student.id}>{student.name}</Link><span className="subtle-text table-email">{student.email}</span></td>
                <td>{student.student_number ?? '—'}</td>
                <td>{student.classes.map(({ name }) => name).join(', ') || '—'}</td>
                <td><span className="state-label" data-active={student.active}>{student.active ? 'Aktif' : 'Nonaktif'}</span></td>
              </tr>
            ))}</tbody>
          </table>
        </div>}
        {page && page.last_page > 1 && (
          <nav className="pagination" aria-label="Halaman siswa">
            <button className="icon-button" type="button" aria-label="Halaman sebelumnya" disabled={page.current_page <= 1}
              onClick={() => turnPage(page.current_page - 1)}><ChevronLeft size={20} aria-hidden="true" /></button>
            <span>Halaman {page.current_page} dari {page.last_page}</span>
            <button className="icon-button" type="button" aria-label="Halaman berikutnya" disabled={page.current_page >= page.last_page}
              onClick={() => turnPage(page.current_page + 1)}><ChevronRight size={20} aria-hidden="true" /></button>
          </nav>
        )}
      </section>
    </>
  )
}
