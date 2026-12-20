import { expect, test } from 'vitest'
import { attendance, wib } from './model'

test('rekap menghitung hadir dan terlambat dari seluruh hasil final', () => {
  expect(attendance({}).percent).toBe('—')
  expect(attendance({ hadir: 2, terlambat: 1, izin: 1, sakit: 1, alfa: 1 }))
    .toEqual({ present: 3, total: 6, percent: '50%' })
})
test('waktu UTC melintasi tanggal di WIB', () => {
  expect(wib('2026-12-31 18:30:00')).toBe('2027-01-01T01:30')
})
