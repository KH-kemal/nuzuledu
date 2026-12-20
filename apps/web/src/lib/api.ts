export class ApiError extends Error {
  constructor(public readonly status: number, message: string, public readonly errors: Record<string, string[]> = {}) {
    super(message)
    this.name = 'ApiError'
  }
}

async function fetchApi(path: string, options: RequestInit, signal?: AbortSignal) {
  const timeout = AbortSignal.timeout(12000)
  try {
    return await fetch(path, {
      credentials: 'same-origin', cache: 'no-store', ...options,
      signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
    })
  } catch {
    if (signal?.aborted) throw signal.reason
    throw new ApiError(0, 'Koneksi terputus. Coba lagi.')
  }
}

export async function api<T = void>(
  path: string,
  { method = 'GET', body, signal }: { method?: string; body?: object; signal?: AbortSignal } = {},
): Promise<T> {
  const headers = new Headers({ Accept: 'application/json' })
  const isForm = body instanceof FormData
  if (body && !isForm) headers.set('Content-Type', 'application/json')
  if (method !== 'GET') {
    const csrf = await fetchApi('/sanctum/csrf-cookie', { headers }, signal)
    if (!csrf.ok) throw new ApiError(csrf.status, 'Sesi belum dapat disiapkan. Coba lagi.')
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='))
    if (cookie) headers.set('X-XSRF-TOKEN', decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)))
  }

  const response = await fetchApi('/api/v1' + path, {
    method, headers, body: isForm ? body : body && JSON.stringify(body),
  }, signal)
  if (response.status === 204 || response.status === 202) return undefined as T
  const data = await response.json().catch(() => null)
  if (!response.ok) {
    if (response.status === 401 && path !== '/login' && !(path === '/me' && method === 'GET')) {
      window.dispatchEvent(new Event('nuzuledu:session-expired'))
    }
    throw new ApiError(response.status, data?.message ?? 'Permintaan belum dapat diproses.', data?.errors)
  }
  if (data === null) throw new ApiError(response.status, 'Respons layanan tidak dapat dibaca.')
  return data as T
}

export function errorMessage(error: unknown) {
  return error instanceof ApiError
    ? Object.values(error.errors).flat()[0] ?? error.message
    : 'Permintaan belum dapat diproses. Coba lagi.'
}
