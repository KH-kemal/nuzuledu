import { useEffect, useState } from 'react'
import { api, errorMessage } from './api'

type ResourceState<T> = { status: 'loading' } | { status: 'error'; message: string } | { status: 'ready'; value: T }

export function useResource<T>(path: string) {
  const [revision, setRevision] = useState(0)
  const key = path + '|' + revision
  const [loaded, setLoaded] = useState<{ key: string; result: ResourceState<T> }>()
  useEffect(() => {
    const controller = new AbortController()
    void api<T>(path, { signal: controller.signal })
      .then((value) => { if (!controller.signal.aborted) setLoaded({ key, result: { status: 'ready', value } }) })
      .catch((error: unknown) => {
        if (!controller.signal.aborted) setLoaded({ key, result: { status: 'error', message: errorMessage(error) } })
      })
    return () => controller.abort()
  }, [key, path])

  return {
    data: loaded?.key === key ? loaded.result : { status: 'loading' } as const,
    reload: () => setRevision((current) => current + 1),
  }
}
