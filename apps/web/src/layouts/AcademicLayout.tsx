import { CalendarDays, ChartColumn, ClipboardList, Library, UserCheck } from 'lucide-react'
import { Activity, UserRound } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { FileSpreadsheet, GraduationCap, LayoutDashboard, LogOut, Menu, PanelLeftClose, PanelLeftOpen, Users, X } from 'lucide-react'
import { Brand, type Site } from '../features/identity/Brand'
import { Tools } from './Tools'
import { useResource } from '../lib/useResource'
import { Link, Navigate, NavLink, Outlet, useLocation } from 'react-router'
import { useSession } from '../features/identity/Session'
import type { Profile, Role } from '../features/identity/types'
import { errorMessage } from '../lib/api'

function navigation(profile: Profile) {
  const base = '/' + profile.role
  return [
    { href: base + '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
    { href: base + '/materials', label: 'Materi', icon: Library },
    { href: base + '/assignments', label: 'Tugas', icon: ClipboardList },
    { href: base + '/grades', label: 'Nilai', icon: ChartColumn },
    { href: base + '/schedules', label: 'Jadwal', icon: CalendarDays },
    { href: base + '/attendance', label: 'Presensi', icon: UserCheck },
    { href: base + (profile.role === 'admin' ? '/monitoring' : '/progress'), label: profile.role === 'admin' ? 'Monitoring' : 'Progres', icon: Activity },
    ...(profile.role === 'admin' ? [
      { href: base + '/students', label: 'Siswa', icon: Users },
      { href: base + '/classes', label: 'Kelas', icon: GraduationCap },
      { href: base + '/reports', label: 'Laporan', icon: FileSpreadsheet },
    ] : []),
    { href: base + '/settings', label: 'Profil', icon: UserRound },
  ]
}

export function AcademicLayout({ role }: { role: Role }) {
  const { session, refresh } = useSession()
  if (session.state === 'loading') return <main className="screen-message" role="status">Memeriksa sesi…</main>
  if (session.state === 'error') return (
    <main className="screen-message"><p role="alert">{session.message}</p><button className="button" onClick={refresh}>Coba lagi</button></main>
  )
  if (session.state === 'signed-out') return <Navigate to="/login" replace />
  if (session.profile.role !== role) return <Navigate to={'/' + session.profile.role + '/dashboard'} replace />
  return <AcademicShell profile={session.profile} />
}

function AcademicShell({ profile }: { profile: Profile }) {
  const { signOut } = useSession()
  const branding = useResource<Site>('/site')
  const site = branding.data.status === 'ready' ? branding.data.value : undefined
  const roleLabel = profile.role === 'admin' ? 'Guru / Admin' : 'Siswa'
  const avatar = profile.avatar_url ? <img className="account-avatar" src={profile.avatar_url} alt="" /> :
    <span className="account-avatar" aria-hidden="true">{profile.name.slice(0,1).toUpperCase()}</span>
  useEffect(() => {
    const root = document.documentElement
    root.dataset.theme = profile.theme
    root.dataset.reduced = String(profile.reduced_motion)
    return () => { delete root.dataset.theme; delete root.dataset.reduced }
  }, [profile.theme, profile.reduced_motion])
  useEffect(() => {
    window.addEventListener('site-change', branding.reload)
    return () => window.removeEventListener('site-change', branding.reload)
  }, [branding.reload])
  const location = useLocation()
  const dialog = useRef<HTMLDialogElement>(null)
  const drawerButton = useRef<HTMLButtonElement>(null)
  const [compact, setCompact] = useState(() => localStorage.getItem('nuzuledu.sidebar') === 'compact')
  const [error, setError] = useState('')
  const [leaving, setLeaving] = useState(false)
  const links = navigation(profile)
  const current = links.find(({ href }) => location.pathname.startsWith(href))?.label ?? 'NuzulEdu'

  function toggleCompact() {
    setCompact(!compact)
    localStorage.setItem('nuzuledu.sidebar', compact ? 'expanded' : 'compact')
  }

  async function logout() {
    setError('')
    setLeaving(true)
    try {
      await signOut()
    } catch (error) {
      setError(errorMessage(error))
    } finally {
      setLeaving(false)
    }
  }

  function menu(close?: () => void) {
    return (
      <nav className="academic-nav" aria-label="Navigasi utama">
        {links.map(({ href, label, icon: Icon }) => (
          <NavLink key={href} to={href} onClick={close} aria-label={label} title={label}>
            <Icon size={20} aria-hidden="true" /> <span>{label}</span>
          </NavLink>
        ))}
      </nav>
    )
  }

  return (
    <div className="academic-shell" data-compact={compact}>
      <a className="skip-link" href="#konten-utama">Langsung ke konten</a>
      <aside className="academic-sidebar">
        <Link to={'/' + profile.role + '/dashboard'} className="brand" aria-label="NuzulEdu">
          <Brand site={site}/>
        </Link>
        <div className="side-user">{avatar}<div><strong>{profile.name}</strong><small>{roleLabel}</small><small title={profile.email}>{profile.email}</small></div></div>
        {menu()}
        <button className="side-exit" aria-label="Keluar" disabled={leaving} onClick={logout}><LogOut size={20}/><span>Keluar</span></button>
      </aside>
      <div className="academic-body">
        <header className="academic-topbar">
          <div className="topbar-location">
            <button type="button" className="icon-button mobile-menu" ref={drawerButton}
              aria-label="Buka navigasi" aria-haspopup="dialog" onClick={() => dialog.current?.showModal()}>
              <Menu size={22} aria-hidden="true" />
            </button>
            <button type="button" className="icon-button desktop-menu" onClick={toggleCompact}
              aria-label={compact ? 'Perluas sidebar' : 'Perkecil sidebar'}>
              {compact ? <PanelLeftOpen size={20} aria-hidden="true" /> : <PanelLeftClose size={20} aria-hidden="true" />}
            </button>
            <div className="greeting"><strong>{current === 'Dashboard' ? profile.name : current}</strong>
              <small>{roleLabel}</small></div>
          </div>
          <div className="topbar-account">
            <Tools key={location.pathname} profile={profile}/>
            <Link to={'/' + profile.role + '/settings'} className="topbar-profile" aria-label="Buka profil">
              {avatar}
            </Link>
          </div>
        </header>
        <main className="academic-content" id="konten-utama" tabIndex={-1}>
          {error && <p className="form-error" role="alert">{error}</p>}
          <Outlet key={new URLSearchParams(location.search).get('task')} context={profile} />
        </main>
      </div>
      <dialog className="academic-drawer" ref={dialog} aria-label="Navigasi NuzulEdu" onClose={() => drawerButton.current?.focus()}>
        <div className="drawer-heading">
          <span className="brand"><Brand site={site}/></span>
          <button className="icon-button" type="button" aria-label="Tutup navigasi" onClick={() => dialog.current?.close()}>
            <X size={22} aria-hidden="true" />
          </button>
        </div>
        {menu(() => dialog.current?.close())}
        <button className="side-exit" disabled={leaving} onClick={()=>{dialog.current?.close(); void logout()}}><LogOut size={20}/>Keluar</button>
      </dialog>
    </div>
  )
}
