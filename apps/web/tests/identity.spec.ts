import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'
import { resolve } from 'node:path'
import { expect, test, type APIRequestContext, type Page } from '@playwright/test'

function fixtureAdmin() {
  const email = 'admin-' + randomUUID() + '@example.test'
  const password = 'Uji-NuzulEdu-' + randomUUID()
  execFileSync('docker', [
    'compose', '--env-file', '.env.test', '-p', 'nuzuledu-m0-test',
    '-f', 'compose.yaml', '-f', 'compose.dev.yaml',
    'exec', '-T', '-e', 'APP_ENV=testing', 'api', 'php', 'tests/Smoke/identity-fixture.php',
  ], { cwd: resolve('../..'), input: JSON.stringify({ email, password }), stdio: ['pipe', 'pipe', 'pipe'] })
  return { email, password }
}

async function signIn(page: Page, email: string, password: string) {
  await page.goto('/login')
  await page.getByLabel('Email', { exact: true }).fill(email)
  await page.getByLabel('Password', { exact: true }).fill(password)
  const login = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/login')
  await page.getByRole('button', { name: 'Masuk', exact: true }).click()
  expect((await login).status()).toBe(200)
}

async function waitForResetMail(request: APIRequestContext, email: string) {
  const mailbox = process.env.NUZULEDU_MAIL_URL ?? 'http://127.0.0.1:18025'
  let id: string | undefined
  await expect.poll(async () => {
    const response = await request.get(mailbox + '/api/v1/messages')
    if (!response.ok()) return false
    const data = await response.json() as { messages?: { ID: string; To: { Address: string }[] }[] }
    id = data.messages?.find((mail) => mail.To.some((recipient) => recipient.Address === email))?.ID
    return Boolean(id)
  }, { timeout: 25000 }).toBe(true)

  const response = await request.get(mailbox + '/api/v1/message/' + id)
  const message = await response.json() as { Text: string }
  const path = message.Text.match(/\/reset-password#[^\s>]+/)?.[0]
  if (!path) throw new Error('Email uji tidak memuat tautan pengaturan password.')
  return path
}

test('guru membuat akun lewat UI, siswa mengatur password dari SMTP dan hak akses ditegakkan', async ({ page, browser, request, baseURL }) => {
  test.setTimeout(360000)
  const admin = fixtureAdmin()
  const suffix = randomUUID().slice(0, 8)
  const className = 'Kelas ' + suffix
  const studentName = 'Siswa ' + suffix
  const studentEmail = suffix + '@example.test'
  const studentPassword = 'Password-Uji-' + randomUUID()

  await signIn(page, admin.email, admin.password)
  await expect(page).toHaveURL(/\/admin\/dashboard$/)
  await page.getByRole('link', { name: 'Kelas', exact: true }).click()
  await page.getByLabel('Nama kelas').fill(className)
  await page.getByRole('button', { name: 'Buat kelas' }).click()
  await expect(page.getByText('Kelas dibuat.', { exact: true })).toBeVisible()
  await page.getByRole('link', { name: 'Siswa', exact: true }).click()
  await page.getByRole('link', { name: 'Tambah siswa' }).click()
  await page.getByLabel('Nama lengkap').fill(studentName)
  await page.getByLabel('Email', { exact: true }).fill(studentEmail)
  await page.getByRole('checkbox', { name: className }).check()
  await page.getByRole('button', { name: 'Buat akun' }).click()
  await expect(page.getByRole('heading', { name: studentName })).toBeVisible()
  const studentId = new URL(page.url()).pathname.split('/').at(-1)
  const resetPath = await waitForResetMail(request, studentEmail)

  const studentContext = await browser.newContext({ baseURL })
  try {
    const studentPage = await studentContext.newPage()
    await studentPage.goto(resetPath)
    await studentPage.getByLabel('Password baru').fill(studentPassword)
    await studentPage.getByLabel('Konfirmasi password').fill(studentPassword)
    await studentPage.getByRole('button', { name: 'Simpan password' }).click()
    await expect(studentPage.getByRole('status')).toContainText('Password berhasil diatur')
    await signIn(studentPage, studentEmail, studentPassword)
    await expect(studentPage).toHaveURL(/\/student\/dashboard$/)
    await expect(studentPage.getByText(className, { exact: true })).toBeVisible()
    await test.step('M2 publikasi, progres dan pengumpulan', async () => {
      const teacher = await page.context().newPage()
      const learner = await studentContext.newPage()
      await teacher.goto('/admin/materials')
      await expect(teacher.getByRole('button', { name: 'Tambah Bab', exact: true })).toHaveCount(0)
      for (const kind of ['Materi', 'Tugas']) {
        if (kind === 'Tugas') await teacher.goto('/admin/assignments')
        await teacher.getByRole('button', { name: 'Tambah ' + kind }).click()
        await teacher.getByLabel('Judul').fill(kind + suffix)
        await teacher.getByRole('combobox', { name: 'Status' }).selectOption('published', { timeout: 10000 })
        await teacher.getByLabel(className, { exact: true }).check()
        if (kind === 'Materi') {
          await teacher.getByRole('textbox', { name: 'Isi', exact: true }).fill('Bacaan ' + suffix)
        }
        if (kind === 'Tugas') await teacher.getByLabel('Tenggat (WIB)').fill('2099-01-01T12:00')
        await teacher.getByRole('button', { name: 'Simpan', exact: true }).click()
        await expect(teacher.getByRole('status')).toHaveText('Disimpan.')
        await expect(teacher.getByText(kind + suffix, { exact: true })).toBeVisible()
      }
      await learner.setViewportSize({ width: 360, height: 800 })
      await learner.goto('/student/materials')
      await learner.getByRole('button', { name: 'Materi' + suffix }).click()
      await expect(learner.getByText('Bacaan ' + suffix)).toBeVisible()
      await expect(learner.getByRole('button', { name: 'Tandai selesai' })).toHaveCount(0)
      await expect(learner.getByRole('article').filter({ hasText: 'Materi' + suffix }).getByText(/Wajib|Belum selesai/)).toHaveCount(0)
      await learner.goto('/student/assignments')
      await learner.getByRole('button', { name: 'Tugas' + suffix }).click()
      await learner.getByLabel('Jawaban').fill('Jawaban ' + suffix)
      const deliveries: number[] = []
      await learner.route('**/api/v1/student/assignments/*/submissions', async route => {
        const responses = await Promise.all([route.fetch(), route.fetch()])
        deliveries.push(...responses.map(response => response.status()))
        await route.fulfill({ response: responses[0] })
      })
      await learner.getByRole('button', { name: 'Kumpulkan tugas' }).click()
      await expect(learner.getByText('Jawaban ' + suffix)).toBeVisible()
      expect(deliveries).toEqual([204, 204])
      await expect(learner.getByText(/Versi 1$/)).toHaveCount(1)
      await expect(learner.getByText(/Versi 2$/)).toHaveCount(0)
      await teacher.getByRole('button', { name: 'Tugas' + suffix }).click()
      await expect(teacher.getByText('Jawaban ' + suffix)).toBeVisible()
      await test.step('M3 revisi, privasi draf dan publikasi', async () => {
        teacher.on('dialog', dialog => dialog.accept())
        await teacher.getByLabel('Umpan balik').fill('Perbaiki ' + suffix)
        await teacher.getByLabel('Minta revisi').check()
        await teacher.getByRole('button', { name: 'Simpan draf' }).click()
        await teacher.getByRole('button', { name: 'Terbitkan draf tersimpan' }).click()
        await expect(teacher.getByText('Terbit · Perlu revisi')).toBeVisible()
        await learner.goto('/student/grades')
        await expect(learner.getByText('Perbaiki ' + suffix)).toBeVisible()
        await learner.getByRole('link', { name: 'Lihat pekerjaan' }).click()
        await learner.getByLabel('Jawaban').fill('Revisi ' + suffix)
        await learner.getByRole('button', { name: 'Kirim revisi' }).click()
        await expect(learner.getByText('Revisi ' + suffix, { exact: true })).toBeVisible()
        await teacher.reload()
        await teacher.getByRole('button', { name: 'Tugas' + suffix }).click()
        await expect(teacher.getByText('Revisi ' + suffix, { exact: true })).toBeVisible()
        await teacher.getByLabel('Skor (maks. 100)').fill('85')
        await teacher.getByLabel('Umpan balik').fill('Bagus ' + suffix)
        await teacher.getByRole('button', { name: 'Simpan draf' }).click()
        await expect(teacher.getByText('Draf privat · Dinilai')).toBeVisible()
        await learner.goto('/student/grades')
        await expect(learner.getByText('Perbaiki ' + suffix)).toBeVisible()
        await expect(learner.getByText('Bagus ' + suffix)).toHaveCount(0)
        await teacher.getByRole('button', { name: 'Terbitkan draf tersimpan' }).click()
        await expect(teacher.getByText('Terbit · Dinilai')).toBeVisible()
        await learner.reload()
        await expect(learner.getByText('Bagus ' + suffix)).toBeVisible()
        await expect(learner.getByText('Rata-rata nilai terbit · 85.00')).toBeVisible()
        await expect(learner.getByText('Perbaiki ' + suffix)).toBeVisible()
      })
      await test.step('M4 publikasi dan presensi serentak', async () => {
        const start = new Date(Date.now() + 8 * 3600000).toISOString().slice(0,16)
        const end = new Date(Date.now() + 9 * 3600000).toISOString().slice(0,16)
        for (const [kind, label] of [['schedules','Jadwal'], ['announcements','Pengumuman'], ['attendance','Presensi']]) {
          await teacher.goto('/admin/' + kind)
          await teacher.getByRole('button', { name: 'Tambah ' + label }).click()
          await teacher.getByLabel('Judul').fill(label + suffix)
          await teacher.getByLabel(className, { exact: true }).check()
          if (kind !== 'announcements') {
            await teacher.getByLabel('Mulai (WIB)').fill(start)
            await teacher.getByLabel('Selesai (WIB)').fill(end)
          }
          if (kind === 'attendance') {
            await teacher.getByRole('combobox', { name: 'Jadwal terkait' }).selectOption({ label: 'Jadwal' + suffix })
          } else {
            await teacher.getByRole('combobox', { name: 'Status' }).selectOption('published')
          }
          await teacher.getByRole('button', { name: 'Simpan', exact: true }).click()
          const card = teacher.getByRole('article').filter({ hasText: label + suffix })
          await expect(card).toBeVisible()
          if (kind === 'attendance') {
            await card.getByRole('button', { name: 'Buka sekarang' }).click()
            await expect(card.getByText('Dibuka')).toBeVisible()
          }
          await learner.goto('/student/' + kind)
          await expect(learner.getByRole('heading', { name: label + suffix })).toBeVisible()
        }
        const codes: number[] = []
        await learner.route('**/api/v1/student/attendance/*/check-in', async route => {
          const responses = await Promise.all([route.fetch(), route.fetch()])
          codes.push(...responses.map(r => r.status()))
          await route.fulfill({ response: responses[0] })
        })
        await learner.getByRole('button', { name: 'Presensi saya' }).click()
        await learner.getByRole('button', { name: 'Catat kehadiran' }).click()
        await expect(learner.getByText('Waktu presensi', { exact: false })).toBeVisible()
        expect(codes).toEqual([204, 204])
        const session = teacher.getByRole('article').filter({ hasText: 'Presensi' + suffix })
        await session.getByRole('button', { name: 'Tutup sesi' }).click()
        await expect(session.getByText('Selesai', { exact: true })).toBeVisible()
        await session.getByRole('button', { name: 'Lihat peserta' }).click()
        await expect(session.getByText(studentName + ' · hadir', { exact: false })).toHaveCount(1)
        await learner.reload()
        await expect(learner.getByText('Kehadiran · 100%')).toBeVisible()
      })
      await test.step('M5 statistik, kalender dan notifikasi', async () => {
        await learner.goto('/student/dashboard')
        await expect(learner.getByText('Rata-rata', {exact:false}).first()).toBeVisible()
        const summary = await learner.request.get('/api/v1/dashboard')
        const metrics = (await summary.json()).stats.metrics
        expect(metrics).toMatchObject({average:85, submission:100, attendance:100})
        expect(metrics).not.toHaveProperty('progress')
        await learner.goto('/student/calendar')
        await expect(learner.getByText('Pengumuman'+suffix, {exact:false}).first()).toBeVisible()
        await learner.goto('/student/notifications')
        await learner.getByRole('button', {name:'Tandai semua dibaca'}).click()
        await expect(learner.getByText('0 belum dibaca', {exact:true})).toBeVisible()
        await teacher.goto('/admin/monitoring')
        await teacher.getByLabel('Nama siswa').fill(studentName)
        await teacher.getByRole('button', {name:'Terapkan filter'}).click()
        await expect(teacher.getByRole('heading',{name:studentName})).toBeVisible()
      })
      await learner.close()
      await teacher.close()
    })
    const privateEndpoint = await studentPage.request.get('/api/v1/admin/students/' + studentId)
    expect(privateEndpoint.status()).toBe(403)
    await studentPage.goto('/admin/students')
    await expect(studentPage).toHaveURL(/\/student\/dashboard$/)

    await studentPage.getByRole('link', { name: 'Kelola profil' }).click()
    await studentPage.getByLabel('Bio').fill('Profil siswa dari pengujian')
    await studentPage.getByRole('button', { name: 'Simpan profil' }).click()
    await expect(studentPage.getByRole('status')).toContainText('Profil disimpan')
    await studentPage.getByLabel('Pilih foto').setInputFiles({
      name: 'foto.png',
      mimeType: 'image/png',
      buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', 'base64'),
    })
    await studentPage.getByRole('button', { name: 'Unggah foto' }).click()
    await expect(studentPage.getByRole('status')).toContainText('Foto profil diperbarui')
    const avatar = studentPage.getByRole('img', { name: 'Foto profil ' + studentName })
    await expect.poll(() => avatar.evaluate((element) => (element as HTMLImageElement).naturalWidth)).toBe(1)
    const session = await studentContext.cookies()
    expect(session.find(({ name }) => name === 'nuzuledu-session')?.httpOnly).toBe(true)

    await page.getByRole('checkbox', { name: 'Akun aktif' }).uncheck()
    await page.getByRole('button', { name: 'Simpan perubahan' }).click()
    await expect(page.getByRole('status')).toContainText('Data siswa disimpan')
    await studentPage.reload()
    await expect(studentPage).toHaveURL(/\/login$/)
    await page.getByRole('button', { name: 'Keluar', exact: true }).click()
    await expect(page).toHaveURL(/\/login$/)
    expect((await page.request.get('/api/v1/me')).status()).toBe(401)
  } finally {
    await studentContext.close()
  }
})

test('CSRF melindungi login dan navigasi mobile dapat dioperasikan dengan keyboard', async ({ page, request }) => {
  const csrf = await request.post('/api/v1/login', { data: { email: 'unknown@example.test', password: 'fixture-password' } })
  expect(csrf.status()).toBe(419)
  const admin = fixtureAdmin()
  await page.setViewportSize({ width: 360, height: 820 })
  await signIn(page, admin.email, admin.password)
  await expect(page).toHaveURL(/\/admin\/dashboard$/)
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(360)
  await page.getByRole('button', { name: 'Buka notifikasi' }).click()
  const notices = page.getByRole('dialog', { name: 'Pemberitahuan' })
  await expect(notices).toBeVisible()
  await expect(notices.getByLabel('Kategori')).toBeVisible()
  await notices.getByLabel('Kategori').selectOption('assignments')
  await notices.getByRole('button', { name: 'Tutup pemberitahuan' }).click()
  await expect(notices).toBeHidden()
  const trigger = page.getByRole('button', { name: 'Buka navigasi' })
  await trigger.focus()
  await page.keyboard.press('Enter')
  const dialog = page.getByRole('dialog', { name: 'Navigasi NuzulEdu' })
  await expect(dialog).toBeVisible()
  for (const name of ['Notifikasi', 'Pengumuman', 'Kalender']) {
    await expect(dialog.getByRole('link', { name, exact: true })).toHaveCount(0)
  }
  await page.keyboard.press('Escape')
  await expect(dialog).toBeHidden()
  await expect(trigger).toBeFocused()
  await trigger.click()
  await dialog.getByRole('link', { name: 'Siswa', exact: true }).click()
  await expect(page).toHaveURL(/\/admin\/students$/)
  await expect(page.getByRole('heading', { name: 'Siswa', exact: true })).toBeVisible()
  for (const width of [768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 900 })
    await expect(page.getByRole('navigation', { name: 'Navigasi utama' })).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width)
  }
  await page.getByRole('button', { name: 'Perkecil sidebar' }).click()
  await page.reload()
  await expect(page.getByRole('button', { name: 'Perluas sidebar' })).toBeVisible()
})

test('M6 tampilan, tema, impor dan ekspor terotorisasi',async({page})=>{
  test.setTimeout(180000)
  const admin=fixtureAdmin()
  await page.setViewportSize({width:1440,height:900})
  await page.goto('/login')
  await expect(page.getByText(/Status layanan · Normal/)).toBeVisible()
  await page.screenshot({path:resolve('../../.cache/login.png')})
  await signIn(page,admin.email,admin.password)
  await expect(page.getByText('Statistik kelas')).toBeVisible()
  await expect(page.getByText('Memuat data…')).toHaveCount(0)
  await page.screenshot({path:resolve('../../.cache/dashboard.png')})
  for(const width of [360,768,1024,1440]){
    await page.setViewportSize({width,height:900})
    expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBe(width)
    if(width===360)await page.screenshot({path:resolve('../../.cache/dashboard-mobile.png')})
  }
  await page.getByRole('button',{name:'Tema gelap'}).click()
  await expect(page.locator('html')).toHaveAttribute('data-theme','dark')
  await page.reload()
  await expect(page.locator('html')).toHaveAttribute('data-theme','dark')
  await page.getByRole('button',{name:'Tema terang'}).click()
  await expect(page.locator('html')).toHaveAttribute('data-theme','light')
  await page.getByRole('link',{name:'Siswa',exact:true}).click()
  await page.getByText('Impor siswa').click()
  const id=randomUUID().slice(0,8)
  await page.locator('input[type=file]').setInputFiles({name:'uji.csv',mimeType:'text/csv',buffer:Buffer.from('name,email,student_number,class\nUji '+id+','+id+'@example.test,,\n')})
  await page.getByText('Pratinjau').click()
  await page.getByText('Buat akun dan kirim tautan').click()
  await expect(page.getByText(/1 akun dibuat/)).toBeVisible()
  await page.getByText('Pratinjau').click()
  await expect(page.getByText(/Email duplikat/)).toBeVisible()
  await page.getByLabel('Pencarian global').fill(id)
  await expect(page.getByRole('link',{name:new RegExp(id)})).toBeVisible()
  await page.getByRole('link',{name:'Laporan',exact:true}).click()
  await page.getByLabel('Cari nama atau email').fill(id)
  const student=page.locator('select[name=student_id]')
  await expect(student.locator('option').last()).toContainText(id)
  await student.selectOption({index:1})
  for(const format of ['csv','xlsx']){
    await page.locator('select[name=format]').selectOption(format)
    await page.getByText('Buat laporan').click()
    const link=page.getByText('Unduh '+format.toUpperCase())
    await expect(link).toBeVisible({timeout:45000})
    const result=await page.request.get((await link.getAttribute('href'))!)
    expect(result.status()).toBe(200)
    if(format==='csv')expect(await result.text()).toContain(id+'@example.test')
    else expect((await result.body()).subarray(0,2).toString()).toBe('PK')
  }
})
