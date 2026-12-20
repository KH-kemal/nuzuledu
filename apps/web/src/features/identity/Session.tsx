import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import { api, ApiError, errorMessage } from '../../lib/api'
import type { Profile, Resource } from './types'

type SessionState =
  | { state: 'loading' }
  | { state: 'signed-out' }
  | { state: 'error'; message: string }
  | { state: 'signed-in'; profile: Profile }

const SessionContext = createContext<{
  session: SessionState
  refresh: () => void
  setProfile: (profile: Profile) => void
  signOut: () => Promise<void>
} | null>(null)

export function SessionProvider({ children }: { children: ReactNode }) {
  const [attempt, setAttempt] = useState(0)
  const [session, setSession] = useState<SessionState>({ state: 'loading' })
  const setProfile = useCallback((profile: Profile) => setSession({ state: 'signed-in', profile }), [])

  useEffect(() => {
    const controller = new AbortController()
    const clear = () => setSession({ state: 'signed-out' })
    window.addEventListener('nuzuledu:session-expired', clear)
    void api<Resource<Profile>>('/me', { signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setProfile(data) })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return
        if (error instanceof ApiError && error.status === 401) clear()
        else setSession({ state: 'error', message: errorMessage(error) })
      })
    return () => {
      controller.abort()
      window.removeEventListener('nuzuledu:session-expired', clear)
    }
  }, [attempt, setProfile])

  return (
    <SessionContext.Provider value={{
      session,
      setProfile,
      refresh: () => { setSession({ state: 'loading' }); setAttempt((current) => current + 1) },
      signOut: async () => {
        try {
          await api('/logout', { method: 'POST' })
        } catch (error) {
          if (!(error instanceof ApiError && error.status === 401)) throw error
        }
        setSession({ state: 'signed-out' })
      },
    }}>{children}</SessionContext.Provider>
  )
}

export function useSession() {
  const context = useContext(SessionContext)
  if (!context) throw new Error('SessionProvider is required')
  return context
}
