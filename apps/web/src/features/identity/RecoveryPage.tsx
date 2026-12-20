import { useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router'
import { api, errorMessage } from '../../lib/api'
import { AccountScreen } from './AccountScreen'
import { PasswordFields } from './PasswordFields'
import { useSession } from './Session'

export function RecoveryPage({ resetting = false }: { resetting?: boolean }) {
  const { hash } = useLocation()
  const navigate = useNavigate()
  const { refresh } = useSession()
  const params = new URLSearchParams(hash.slice(1))
  const email = params.get('email')
  const token = params.get('token')
  const missing = resetting && (!email || !token)
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState(false)
  const [error, setError] = useState('')

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return
    const form = new FormData(event.currentTarget)
    setBusy(true)
    setError('')
    try {
      const body = resetting
        ? { email, token, password: form.get('password'), password_confirmation: form.get('password_confirmation') }
        : { email: form.get('email') }
      await api(resetting ? '/reset-password' : '/forgot-password', { method: 'POST', body })
      if (resetting) {
        refresh()
        navigate('/reset-password', { replace: true })
      }
      setDone(true)
    } catch (error) {
      setError(errorMessage(error))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AccountScreen
      title={resetting ? 'Atur password' : 'Lupa password'}
      description={resetting ? 'Buat password baru untuk mengakses akun Anda.' : 'Masukkan email yang terdaftar pada akun NuzulEdu.'}
    >
      {done ? <p role="status" className="form-success">
        {resetting ? 'Password berhasil diatur. Silakan masuk kembali.' : 'Jika email terdaftar dan akun aktif, tautan reset akan dikirim.'}
      </p> : missing ? (
        <div className="form-stack">
          <p role="alert" className="form-error">Tautan reset tidak lengkap. Gunakan tautan dari email atau minta tautan baru.</p>
          <Link to="/forgot-password">Minta tautan baru</Link>
        </div>
      ) : (
        <form className="form-stack" onSubmit={submit}>
          {resetting ? <PasswordFields /> : <label>Email <input name="email" type="email" autoComplete="username" maxLength={254} required /></label>}
          {error && <p role="alert" className="form-error">{error}</p>}
          <button className="button" disabled={busy}>{busy ? 'Memproses…' : resetting ? 'Simpan password' : 'Kirim tautan reset'}</button>
        </form>
      )}
      <Link to="/login">Kembali ke masuk</Link>
    </AccountScreen>
  )
}
