import { useState, type FormEvent } from 'react'
import { UserRound } from 'lucide-react'
import { useOutletContext } from 'react-router'
import { api, ApiError, errorMessage } from '../../lib/api'
import { ConfirmDialog } from '../../lib/ConfirmDialog'
import { PasswordFields } from './PasswordFields'
import { useResource } from '../../lib/useResource'
import type { Site } from './Brand'
import { useSession } from './Session'
import type { Profile, Resource } from './types'

export function ProfilePage() {
  const profile = useOutletContext<Profile>()
  const { setProfile } = useSession()
  const site = useResource<Site>('/site')
  const [notice, setNotice] = useState<{ area: string; error: boolean; text: string }>()
  const [pending, setPending] = useState('')
  const [confirmRemove, setConfirmRemove] = useState(false)

  async function perform(area: string, success: string, action: () => Promise<void>) {
    if (pending) return
    setPending(area)
    setNotice(undefined)
    try {
      await action()
      setNotice({ area, error: false, text: success })
    } catch (error) {
      setNotice({ area, error: true, text: errorMessage(error) })
    } finally {
      setPending('')
    }
  }

  function message(area: string) {
    if (notice?.area !== area) return null
    return <p className={notice.error ? 'form-error' : 'form-success'} role={notice.error ? 'alert' : 'status'}>{notice.text}</p>
  }

  function updateProfile(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    void perform('profile', 'Profil disimpan.', async () => {
      const { data } = await api<Resource<Profile>>('/me', { method: 'PATCH', body: {
        name: form.get('name'), bio: form.get('bio') || null,
      } })
      setProfile(data)
    })
  }

  function updateAvatar(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const data = new FormData(form)
    void perform('avatar', 'Foto profil diperbarui.', async () => {
      const file = data.get('avatar')
      if (file instanceof File && file.size > 2 * 1024 * 1024) throw new ApiError(422, 'Foto maksimal 2 MiB.')
      const result = await api<Resource<Profile>>('/me/avatar', { method: 'POST', body: data })
      setProfile(result.data)
      form.reset()
    })
  }

  function changePassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const data = new FormData(form)
    void perform('password', 'Password diubah. Sesi lain telah dicabut.', async () => {
      await api('/me/password', { method: 'PATCH', body: Object.fromEntries(data) })
      form.reset()
    })
  }

  return (
    <>
      <header className="page-heading"><h1>Profil</h1><p>Kelola informasi dan keamanan akun Anda.</p></header>
      <div className="identity-grid">
        <section className="identity-card form-stack" aria-labelledby="profile-heading">
          <h2 id="profile-heading">Informasi pribadi</h2>
          <dl className="account-details">
            <div><dt>Email</dt><dd>{profile.email}</dd></div>
            {profile.role === 'student' && <>
              <div><dt>Nomor siswa</dt><dd>{profile.student_number ?? 'Belum diisi'}</dd></div>
              <div><dt>Kelas</dt><dd>{profile.classes.map(({ name }) => name).join(', ') || 'Belum dikelompokkan'}</dd></div>
            </>}
          </dl>
          <form className="form-stack" onSubmit={updateProfile}>
            <label>Nama lengkap <input name="name" defaultValue={profile.name} maxLength={120} required /></label>
            <label>Bio <textarea name="bio" defaultValue={profile.bio ?? ''} rows={3} maxLength={500} /></label>
            {message('profile')}
            <button className="button" disabled={pending !== ''}>{pending === 'profile' ? 'Menyimpan…' : 'Simpan profil'}</button>
          </form>
        </section>
        <section className="identity-card form-stack" aria-labelledby="avatar-heading">
          <h2 id="avatar-heading">Foto profil</h2>
          {profile.avatar_url
            ? <img className="profile-avatar" src={profile.avatar_url} alt={'Foto profil ' + profile.name} />
            : <span className="profile-avatar" aria-hidden="true"><UserRound size={32} /></span>}
          <form className="form-stack" onSubmit={updateAvatar}>
            <label>Pilih foto <input name="avatar" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="avatar-hint" required /></label>
            <p id="avatar-hint" className="subtle-text">JPEG, PNG, atau WebP, maksimal 2 MiB.</p>
            {message('avatar')}
            <div className="form-actions">
              <button className="button" disabled={pending !== ''}>{pending === 'avatar' ? 'Memproses…' : 'Unggah foto'}</button>
              {profile.avatar_url && <button type="button" className="button secondary" disabled={pending !== ''}
                onClick={() => setConfirmRemove(true)}>Hapus foto</button>}
            </div>
          </form>
        </section>
        <section className="identity-card form-stack" aria-labelledby="password-heading">
          <h2 id="password-heading">Ubah password</h2>
          <form className="form-stack" onSubmit={changePassword}>
            <label>Password saat ini <input type="password" name="current_password" autoComplete="current-password" required /></label>
            <PasswordFields />
            {message('password')}
            <button className="button" disabled={pending !== ''}>{pending === 'password' ? 'Menyimpan…' : 'Ubah password'}</button>
          </form>
        </section>
        <section className="identity-card form-stack">
          <h2>Aksesibilitas</h2>
          <label className="check-label"><input type="checkbox" checked={profile.reduced_motion} disabled={!!pending} onChange={e=>{
            const reduced_motion=e.target.checked
            void perform('motion','Preferensi disimpan.',async()=>{
              await api('/me/preferences',{method:'PATCH',body:{theme:profile.theme,reduced_motion}})
              setProfile({...profile,reduced_motion})
            })
          }}/>Kurangi gerakan</label>{message('motion')}
        </section>
        {profile.role==='admin' && <section className="identity-card form-stack">
          <h2>Identitas situs</h2>
          {site.data.status==='ready'?<form className="form-stack" onSubmit={e=>{
            e.preventDefault()
            const body=new FormData(e.currentTarget)
            void perform('site','Identitas situs disimpan.',async()=>{
              await api('/admin/site',{method:'POST',body})
              site.reload()
              window.dispatchEvent(new Event('site-change'))
            })
          }}>
            <label>Nama situs<input name="name" maxLength={50} required defaultValue={site.data.value.name}/></label>
            <label>Mata pelajaran<input name="subject" maxLength={120} defaultValue={site.data.value.subject??''}/></label>
            <label>Informasi guru<input name="teacher" maxLength={120} defaultValue={site.data.value.teacher??''}/></label>
            <label>Logo publik (PNG, JPEG, WebP hingga 2 MiB)<input name="logo" type="file" accept="image/png,image/jpeg,image/webp"/></label>
            {site.data.value.logo && <label className="check-label"><input type="checkbox" name="remove_logo" value="1"/>Gunakan logo bawaan</label>}
            <button className="button" disabled={!!pending}>Simpan identitas</button>
          </form>:site.data.status==='loading'?'Memuat…':<button onClick={site.reload}>Coba lagi</button>}
          {message('site')}
        </section>}
      </div>
      {confirmRemove && <ConfirmDialog title="Hapus foto profil" message="Foto profil akan dihapus dari akun Anda."
        confirmLabel="Hapus foto" busy={pending === 'avatar'} onClose={() => setConfirmRemove(false)}
        onConfirm={() => void perform('avatar', 'Foto profil dihapus.', async () => {
          try {
            await api('/me/avatar', { method: 'DELETE' })
            setProfile({ ...profile, avatar_url: null })
          } finally {
            setConfirmRemove(false)
          }
        })} />}
    </>
  )
}
