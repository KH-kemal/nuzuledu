import { ArrowRight, UserRound, Users } from 'lucide-react'
import { Link, useOutletContext } from 'react-router'
import { DashboardSummary } from '../overview/Overview'
import type { Profile } from './types'

export function DashboardPage() {
  const profile = useOutletContext<Profile>()
  return (
    <>
      <section aria-labelledby="welcome-title">
        <h1 id="welcome-title">{profile.role==='admin'?'Ringkasan kelas':'Ringkasan belajar'}</h1>
        {profile.classes.length > 0 && <ul className="profile-classes">{profile.classes.map(({ id, name }) => <li key={id}>{name}</li>)}</ul>}
      </section>
      <DashboardSummary />
      <div className="dashboard-actions">
        {profile.role === 'admin' && <Link className="dashboard-link identity-card" to="/admin/students">
          <Users size={20} aria-hidden="true" /> <span>Kelola siswa</span><ArrowRight size={18} aria-hidden="true" />
        </Link>}
        <Link className="dashboard-link identity-card" to={'/' + profile.role + '/settings'}>
          <UserRound size={20} aria-hidden="true" /> <span>Kelola profil</span><ArrowRight size={18} aria-hidden="true" />
        </Link>
      </div>
    </>
  )
}
