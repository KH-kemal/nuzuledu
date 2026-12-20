export type Role = 'admin' | 'student'

export interface ClassSummary { id: number; name: string; students_count?: number }
export interface Resource<T> { data: T }

export interface Profile {
  theme: 'light' | 'dark'
  reduced_motion: boolean
  id: number
  name: string
  email: string
  role: Role
  bio: string | null
  avatar_url: string | null
  student_number: string | null
  classes: ClassSummary[]
}
