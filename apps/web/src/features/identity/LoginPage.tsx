import { useState, type FormEvent } from 'react'
import { Eye, EyeOff, LockKeyhole, LogIn, Mail } from 'lucide-react'
import { Link, Navigate } from 'react-router'
import { api, errorMessage } from '../../lib/api'
import { useSession } from './Session'
import { AccountScreen } from './AccountScreen'
import type { Profile, Resource } from './types'

export function LoginPage() {
  const { session, setProfile } = useSession()
  const [busy, setBusy] = useState(false)
  const [show, reveal] = useState(false)
  const saved = localStorage.getItem('nuzuledu.email') ?? ''
  const [error, setError] = useState('')

  if (session.state === 'signed-in') return <Navigate to={'/' + session.profile.role + '/dashboard'} replace />

  async function login(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy) return
    const form = new FormData(event.currentTarget)
    setBusy(true)
    setError('')
    try {
      const { data } = await api<Resource<Profile>>('/login', {
        method: 'POST', body: { email: form.get('email'), password: form.get('password') },
      })
      if (form.has('remember')) localStorage.setItem('nuzuledu.email', data.email)
      else localStorage.removeItem('nuzuledu.email')
      setProfile(data)
    } catch (error) {
      setError(errorMessage(error))
    } finally {
      setBusy(false)
    }
  }

  return (
    <AccountScreen title="Masuk" description="Masuk dengan akun yang diberikan oleh guru Anda.">
      <form className="form-stack" onSubmit={login}>
        <label>Email <span className="entry-field"><Mail size={19} aria-hidden="true" /><input name="email" type="email" defaultValue={saved} autoComplete="username" maxLength={254} placeholder="nama@email.com" required /></span></label>
        <div><label htmlFor="login-password">Password</label>
          <div className="entry-field"><LockKeyhole size={19} aria-hidden="true" />
            <input id="login-password" name="password" type={show?'text':'password'} autoComplete="current-password" placeholder="Masukkan password" required />
            <button type="button" className="icon-button" aria-label={show?'Sembunyikan password':'Tampilkan password'} onClick={()=>reveal(!show)}>{show?<EyeOff size={19}/>:<Eye size={19}/>}</button>
          </div>
        </div>
        <div className="entry-options"><label><input type="checkbox" name="remember" defaultChecked={!!saved}/> Ingat email</label><Link to="/forgot-password">Lupa password?</Link></div>
        {error && <p className="form-error" role="alert">{error}</p>}
        <button className="button" disabled={busy || session.state === 'loading'}>
          <LogIn size={18} aria-hidden="true" /> {busy ? 'Sedang masuk…' : 'Masuk'}
        </button>
      </form>
    </AccountScreen>
  )
}
