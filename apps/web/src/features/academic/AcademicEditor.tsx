import type { FormEvent } from 'react'
import type { ClassSummary } from '../identity/types'
import { formBody, labels, wib, type Change, type Entry, type Kind } from './model'

export function AttachmentField() {
  return <label>Lampiran (PDF, JPG atau PNG · maksimal 5 MB)
    <input name="file" type="file" accept=".jpg,.jpeg,.pdf,.png" />
  </label>
}

export function AcademicEditor({ kind, entry, groups, schedules, change, cancel, busy }: {
  kind: Kind; entry?: Entry; groups: ClassSummary[]; schedules: Entry[]
  change: Change; cancel: () => void; busy: boolean
}) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const data = formBody(event.currentTarget)
    if (entry) {
      data.set('id', String(entry.id))
      data.set('version', String(entry.version))
    }
    if (kind === 'announcements') data.set('pinned', data.has('pinned') ? '1' : '0')
    if (data.get('status') === 'cancelled' && !window.confirm('Batalkan jadwal dan sesi terkait yang belum final?')) return
    change('/admin/academic/' + kind, labels[kind] + ' disimpan.', data)
  }
  return <form className="identity-card form-stack" onSubmit={submit}>
    <h2>{entry ? 'Edit' : 'Tambah'} {labels[kind]}</h2>
    <label>Judul<input name="title" maxLength={180} required defaultValue={entry?.title} /></label>
    {kind === 'attendance' && <label>Jadwal terkait
      <select name="schedule_id">
        <option value="">Tanpa jadwal</option>
        {schedules.filter(s => s.status === 'published').map(s => <option key={s.id} value={s.id}>{s.title}</option>)}
      </select>
    </label>}
    {kind !== 'announcements' && <div className="lesson-grid">
      <label>Mulai (WIB)<input name="start_at" type="datetime-local" required defaultValue={wib(entry?.start_at)} /></label>
      <label>Selesai (WIB)<input name="end_at" type="datetime-local" required defaultValue={wib(entry?.end_at)} /></label>
      {kind === 'attendance' && <label>Batas tepat waktu (WIB, opsional)<input name="cutoff_at" type="datetime-local" /></label>}
    </div>}
    {kind === 'schedules' && <>
      <div className="lesson-grid">
        <label>Mode<select name="mode" defaultValue={entry?.mode ?? 'offline'}>
          <option value="offline">Tatap muka</option><option value="online">Daring</option>
        </select></label>
        <label>Lokasi<input name="location" maxLength={220} defaultValue={entry?.location ?? ''} /></label>
      </div>
      <label>Tautan rapat<input name="link" type="url" defaultValue={entry?.link ?? ''} /></label>
    </>}
    <label>{kind === 'announcements' ? 'Isi pengumuman' : 'Deskripsi'}
      <textarea name="body" rows={4} maxLength={20000} defaultValue={entry?.body ?? ''} />
    </label>
    {kind !== 'attendance' && <label>Status<select name="status" defaultValue={entry?.status ?? 'draft'}>
      <option value="draft">Draf</option><option value="published">Terbit</option>
      {kind === 'schedules' && <option value="cancelled">Dibatalkan</option>}
    </select></label>}
    {kind === 'announcements' && <>
      <label>Waktu terbit (WIB, kosong untuk sekarang)<input name="publish_at" type="datetime-local" defaultValue={wib(entry?.publish_at)} /></label>
      <label>Prioritas<select name="priority" defaultValue={entry?.priority ?? 'normal'}>
        <option value="normal">Biasa</option><option value="important">Penting</option>
      </select></label>
      <label><input name="pinned" type="checkbox" defaultChecked={entry?.pinned} />Sematkan di atas</label>
      <AttachmentField />
      {entry?.filename && <label><input name="remove_file" type="checkbox" value="1" />Hapus {entry.filename}</label>}
    </>}
    {!!groups.length && <fieldset><legend>Target kelas · kosong untuk semua</legend>
      {groups.map(g => <label key={g.id}><input type="checkbox" name="class_ids[]" value={g.id}
        defaultChecked={entry?.class_ids.includes(g.id)} />{g.name}</label>)}
    </fieldset>}
    {kind === 'attendance' && <p>Sesi dibuka otomatis pada waktu mulai. Peserta harus memenuhi target sesi dan jadwal terkait saat dibuka.</p>}
    <div className="lesson-row">
      <button className="button" disabled={busy}>Simpan</button>
      <button type="button" disabled={busy} onClick={cancel}>Batal</button>
    </div>
  </form>
}
