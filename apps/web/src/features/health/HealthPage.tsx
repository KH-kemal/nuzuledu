import { Activity, CircleAlert, CircleCheck, LoaderCircle, RefreshCw } from 'lucide-react'
import { Brand } from '../identity/Brand'
import { useEffect, useState } from 'react'

type HealthState =
  | { status: 'loading' }
  | { status: 'ready'; checkedAt: Date }
  | { status: 'unavailable'; requestId?: string }

const statusContent = {
  loading: { icon: LoaderCircle, title: 'Memeriksa koneksi', text: 'Mohon tunggu sebentar.' },
  ready: { icon: CircleCheck, title: 'Layanan siap', text: 'Pemeriksaan koneksi berhasil.' },
  unavailable: { icon: CircleAlert, title: 'Layanan belum siap', text: 'Periksa kembali dalam beberapa saat.' },
}

const timeFormat = new Intl.DateTimeFormat('id-ID', {
  timeStyle: 'medium',
  timeZone: 'Asia/Jakarta',
})

export function HealthPage() {
  const [health, setHealth] = useState<HealthState>({ status: 'loading' })
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const controller = new AbortController()

    async function checkHealth() {
      try {
        const response = await fetch('/api/v1/health', {
          headers: { Accept: 'application/json' },
          cache: 'no-store',
          signal: AbortSignal.any([controller.signal, AbortSignal.timeout(8000)]),
        })
        const body: { status?: unknown; request_id?: unknown } = await response.json()
        if (controller.signal.aborted) return

        if (response.ok && body.status === 'ready') {
          setHealth({ status: 'ready', checkedAt: new Date() })
        } else {
          const requestId = typeof body.request_id === 'string' ? body.request_id : undefined
          setHealth({ status: 'unavailable', requestId })
        }
      } catch {
        if (!controller.signal.aborted) setHealth({ status: 'unavailable' })
      }
    }

    void checkHealth()
    return () => controller.abort()
  }, [attempt])

  const { icon: StatusIcon, title, text } = statusContent[health.status]
  const loading = health.status === 'loading'

  function retry() {
    if (loading) return
    setHealth({ status: 'loading' })
    setAttempt((current) => current + 1)
  }

  return (
    <>
      <a className="skip-link" href="#konten">Langsung ke konten</a>
      <header className="topbar">
        <div className="container brand">
          <Brand/>
        </div>
      </header>

      <main id="konten" className="container overview" tabIndex={-1}>
        <div className="intro">
          <span className="intro-icon"><Activity size={26} aria-hidden="true" /></span>
          <h1>Status layanan</h1>
          <p>Pantau kesiapan platform pembelajaran NuzulEdu.</p>
        </div>

        <section className="status-card" aria-labelledby="status-card-title">
          <h2 id="status-card-title">Koneksi platform</h2>
          <div className="status-detail" data-status={health.status} role="status" aria-atomic="true">
            <StatusIcon className="status-icon" size={23} aria-hidden="true" />
            <div>
              <p className="status-title">{title}</p>
              <p className="status-description">{text}</p>
              {health.status === 'ready' && (
                <p className="status-meta">
                  Diperiksa pukul <time dateTime={health.checkedAt.toISOString()}>{timeFormat.format(health.checkedAt)} WIB</time>
                </p>
              )}
              {health.status === 'unavailable' && health.requestId && (
                <p className="status-meta">ID permintaan <code>{health.requestId}</code></p>
              )}
            </div>
          </div>
          <button type="button" className="button" aria-disabled={loading} onClick={retry}>
            <RefreshCw size={17} aria-hidden="true" />
            Periksa lagi
          </button>
        </section>
      </main>
    </>
  )
}
