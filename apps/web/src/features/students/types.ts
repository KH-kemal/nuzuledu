import type { ClassSummary } from '../identity/types'

export interface Student {
  id: number
  name: string
  email: string
  student_number: string | null
  bio: string | null
  active: boolean
  classes: ClassSummary[]
}

export interface StudentDetail extends Student {
  history: { action: string; at: string; actor_name: string | null }[]
}

export interface StudentList {
  data: Student[]
  meta: { current_page: number; last_page: number; total: number }
}
