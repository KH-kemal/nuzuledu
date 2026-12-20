import { expect, test } from 'vitest'
import { summarize, type Grade } from './GradesPage'

test('rata-rata hanya memakai skor terbit terbaru per siswa dan tugas, termasuk nol', () => {
  const row = { student_id: 1, assignment_id: 1, score: 25, max_score: 50, published_at: '2026-12-20' } as Grade
  const result = summarize([
    { ...row, published_at: null, score: 50 },
    { ...row, score: null },
    row,
    { ...row, score: 40 },
    { ...row, assignment_id: 2, score: 0 },
    { ...row, student_id: 2, score: 50 },
  ])
  expect(result.average).toBe('50.00')
  expect(result.values).toHaveLength(3)
  expect(summarize([{...row,weight:3},{...row,assignment_id:2,weight:1,score:0}]).average).toBe('37.50')
  expect(summarize([]).average).toBe('—')
})
