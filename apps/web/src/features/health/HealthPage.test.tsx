import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, expect, it, vi } from 'vitest'
import { HealthPage } from './HealthPage'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

it('shows loading while the real request is pending and renders readiness', async () => {
  let respond!: (response: Response) => void
  const request = vi.fn(() => new Promise<Response>((resolve) => { respond = resolve }))
  vi.stubGlobal('fetch', request)

  render(<HealthPage />)
  expect(screen.getByRole('status').textContent).toContain('Memeriksa koneksi')
  expect(screen.getByRole('button').getAttribute('aria-disabled')).toBe('true')
  fireEvent.click(screen.getByRole('button'))
  expect(request).toHaveBeenCalledTimes(1)

  respond(Response.json({ status: 'ready' }))
  expect(await screen.findByText('Layanan siap')).toBeDefined()
  expect(request).toHaveBeenCalledWith('/api/v1/health', expect.objectContaining({ cache: 'no-store' }))
})

it('renders the Laravel failure and can retry successfully', async () => {
  const requestId = '56182c18-db87-4d46-8d36-33ec1bc2c460'
  const request = vi.fn()
    .mockResolvedValueOnce(Response.json({ status: 'unavailable', request_id: requestId }, { status: 503 }))
    .mockResolvedValueOnce(Response.json({ status: 'ready' }))
  vi.stubGlobal('fetch', request)

  render(<HealthPage />)
  expect(await screen.findByText('Layanan belum siap')).toBeDefined()
  expect(screen.getByText(requestId)).toBeDefined()
  fireEvent.click(screen.getByRole('button', { name: 'Periksa lagi' }))
  expect(await screen.findByText('Layanan siap')).toBeDefined()
})

it('handles a network error or unexpected response without displaying ready', async () => {
  const request = vi.fn()
    .mockRejectedValueOnce(new TypeError('network error'))
    .mockResolvedValueOnce(Response.json({ status: 'unknown' }))
  vi.stubGlobal('fetch', request)

  render(<HealthPage />)
  expect(await screen.findByText('Layanan belum siap')).toBeDefined()
  fireEvent.click(screen.getByRole('button', { name: 'Periksa lagi' }))
  expect(await screen.findByText('Layanan belum siap')).toBeDefined()
  expect(request).toHaveBeenCalledTimes(2)
})
