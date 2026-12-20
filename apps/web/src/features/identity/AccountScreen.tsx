import type { ReactNode } from 'react'
import { Brand, type Site } from './Brand'
import { StudyArt } from './StudyArt'
import { useResource } from '../../lib/useResource'
import { Link } from 'react-router'

export function AccountScreen({ title, description, children }: { title: string; description: string; children: ReactNode }) {
  const siteState = useResource<Site>('/site').data
  const site = siteState.status === 'ready' ? siteState.value : undefined
  const health = useResource<{status:string}>('/health').data
  const ready = health.status === 'ready' && health.value.status === 'ready'
  return (
    <main className="entry-screen">
      <aside className="entry-hero">
        <Link to="/" className="brand"><Brand site={site} /></Link>
        <div className="entry-message">
          <h1>Ruang belajar<br/>{site?.name || 'NuzulEdu'}</h1>
          <p>{description}</p>
          <StudyArt />
        </div>
        <Link className="entry-health" data-ready={ready} to="/status">Status layanan · {health.status==='loading'?'Memeriksa…':ready?'Normal':'Periksa layanan'}</Link>
      </aside>
      <div className="entry-panel">
        <section className="identity-card form-stack entry-card" aria-labelledby="account-heading">
          <div className="brand"><Brand site={site} /></div>
          <h2 id="account-heading">{title}</h2>
          <p className="subtle-text">{title==='Masuk'?'Silakan masuk ke akun '+(site?.name || 'NuzulEdu')+' Anda.':description}</p>
          {children}
          <small>Butuh bantuan? Hubungi admin sekolah Anda.</small>
          <Link className="entry-mobile-status" to="/status">Status layanan</Link>
        </section>
      </div>
    </main>
  )
}
