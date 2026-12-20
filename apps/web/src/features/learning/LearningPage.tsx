import { GradeEditor, GradeRecord, grades, type Grade } from './GradesPage'
import { useSearchParams } from 'react-router'
import { useEffect, useState, type FormEvent } from 'react'
import { api, errorMessage } from '../../lib/api'
import './learning.css'

const names = { chapters: 'Bab', materials: 'Materi', assignments: 'Tugas' }
type Kind = keyof typeof names
type Attachment = { id: number; name: string; mime: string }
type Content = { file?: Attachment; link?: string }
type Item = Content & {
  id: number; title: string; kind: Kind; body: string; position: number
  status: 'published' | 'hidden' | 'draft'; publish_at: string; class_ids: number[]
  chapter_id: number; material_id: number; required: boolean; completed: number; opened: string
  due_at: string; late: boolean; resubmit: boolean; max_score: number; extensions: string; max_mb: number
  weight: number
}
type Work = Content & { id: number; student_id: number; name: string; version: number; text: string; late: boolean; submitted_at: string }
type Group = { id: number; name: string }
type Batch<T> = { items: T[]; more: boolean; classes: Group[]; pending: string[] }
type Catalog = Record<Kind, Item[]> & { classes: Group[] }

async function pages<T>(path: string, signal: AbortSignal) {
  const first = await api<Batch<T>>(path + 'page=1', { signal })
  let more = first.more
  for (let page = 2; more; page++) {
    const next = await api<Batch<T>>(path + 'page=' + page, { signal })
    first.items.push(...next.items)
    more = next.more
  }
  return first
}
function wib(value?: string) {
  return value ? new Date(Date.parse(value.replace(' ', 'T') + 'Z') + 7 * 3600000).toISOString().slice(0, 16) : ''
}
function time(value: string) { return wib(value).replace('T', ' ') + ' WIB' }

function Reading({ item, text }: { item: Content; text?: string }) {
  const url = '/api/v1/learning/files/' + item.file?.id
  const mime = item.file?.mime ?? ''
  return <>
    {text && <div className="lesson-text">{text.split(/(\*\*[^*]+\*\*|_[^_]+_)/g).map((s,i) =>
      s.startsWith('**') && s.endsWith('**') ? <strong key={i}>{s.slice(2,-2)}</strong> :
      s.startsWith('_') && s.endsWith('_') && s.length > 2 ? <em key={i}>{s.slice(1,-1)}</em> : s)}</div>}
    {item.link && <a href={item.link} target="_blank" rel="noopener noreferrer">{item.link}</a>}
    {item.file && <div className="form-stack">
      {mime.startsWith('image/') && <img loading="lazy" src={url+'?preview=1'} alt={item.file.name} />}
      {mime.startsWith('video/') && <video controls preload="none" src={url+'?preview=1'} />}
      {mime === 'application/pdf' && <a href={url+'?preview=1'} target="_blank" rel="noopener noreferrer">Pratinjau PDF</a>}
      <a href={url}>Unduh {item.file.name}</a>
    </div>}
  </>
}

function Editor({ kind, item, catalog, save, cancel, busy }: {
  kind: Kind; item?: Item; catalog: Catalog; save: (data: FormData) => void; cancel: () => void; busy: boolean
}) {
  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const data = new FormData(e.currentTarget)
    if (item) data.set('id', String(item.id))
    for (const field of ['publish_at','due_at']) if (data.get(field)) data.set(field, data.get(field) + ':00+07:00')
    for (const field of ['required','late','resubmit']) data.set(field, data.has(field) ? '1' : '0')
    if (!(data.get('file') as File).size) data.delete('file')
    save(data)
  }
  return <form className="identity-card form-stack" onSubmit={submit}>
    <h2>{item ? 'Edit' : 'Tambah'} {names[kind]}</h2>
    <label>Judul<input name="title" required maxLength={180} defaultValue={item?.title} /></label>
    {kind !== 'chapters' && <label>Bab<select name="chapter_id" required={kind === 'materials'} defaultValue={item?.chapter_id ?? ''}>
      <option value="">Pilih bab</option>{catalog.chapters.map(c=><option value={c.id} key={c.id}>{c.title}</option>)}</select></label>}
    {kind === 'assignments' && <label>Materi terkait<select name="material_id" defaultValue={item?.material_id ?? ''}>
      <option value="">Tanpa materi</option>{catalog.materials.map(c=><option value={c.id} key={c.id}>{c.title}</option>)}</select></label>}
    <label>{kind === 'assignments' ? 'Instruksi' : 'Isi'}<textarea rows={5} name="body" placeholder="Gunakan **tebal** atau _miring_" defaultValue={item?.body ?? ''} /></label>
    <label>Tautan atau YouTube<input name="link" type="url" defaultValue={item?.link ?? ''} /></label>
    <label>Lampiran hingga 25 MB<input type="file" name="file" accept=".pdf,.docx,.pptx,.png,.jpg,.jpeg,.mp4,.webm" /></label>
    {item?.file && <label><input type="checkbox" name="remove_file" value="1" />Hapus {item.file.name}</label>}
    <div className="lesson-grid">
      <label>Urutan<input type="number" name="position" required min="1" defaultValue={item?.position ?? catalog[kind].length+1} /></label>
      <label>Status<select name="status" defaultValue={item?.status ?? 'draft'}><option value="draft">Draf</option><option value="published">Terbit</option><option value="hidden">Tersembunyi</option></select></label>
      <label>Waktu terbit (WIB, kosong untuk sekarang)<input type="datetime-local" name="publish_at" defaultValue={wib(item?.publish_at)} /></label>
    </div>
    {!!catalog.classes.length && <fieldset><legend>Target kelas · kosong untuk semua</legend>
      {catalog.classes.map(c=><label key={c.id}><input type="checkbox" name="class_ids[]" value={c.id} defaultChecked={item?.class_ids.includes(c.id)} />{c.name}</label>)}</fieldset>}
    {kind === 'materials' && <label><input type="checkbox" name="required" defaultChecked={item?.required ?? true} />Materi wajib</label>}
    {kind === 'assignments' && <>
      <div className="lesson-grid">
        <label>Tenggat (WIB)<input type="datetime-local" name="due_at" required defaultValue={wib(item?.due_at)} /></label>
        <label>Nilai maksimal<input type="number" required min="1" max="10000" name="max_score" defaultValue={item?.max_score ?? 100} /></label>
        <label>Bobot nilai<input type="number" required min="0.01" step="0.01" max="1000" name="weight" defaultValue={item?.weight ?? 1}/></label>
        <label>Batas berkas (MB)<input type="number" required min="1" max="25" name="max_mb" defaultValue={item?.max_mb ?? 5} /></label>
      </div>
      <label>Format diizinkan, pisahkan dengan koma<input name="extensions" required defaultValue={item?.extensions ?? 'pdf,docx,pptx,jpg,jpeg,png'} /></label>
      <label><input type="checkbox" name="late" defaultChecked={item?.late} />Izinkan terlambat</label>
      <label><input type="checkbox" name="resubmit" defaultChecked={item?.resubmit} />Izinkan pengumpulan ulang</label>
    </>}
    <div className="lesson-row"><button className="button" disabled={busy}>Simpan</button><button type="button" onClick={cancel}>Batal</button></div>
  </form>
}

function Assignment({ item, admin }: { item: Item; admin: boolean }) {
  const [batch,setBatch] = useState<Batch<Work>>()
  const [records, setRecords] = useState<Grade[]>([])
  const requested = records.find(g => g.submission_id === batch?.items[0]?.id)?.revision
  const [revision,refresh] = useState(0)
  const [error,fail] = useState('')
  const [busy,setBusy] = useState(false)
  const [key,setKey] = useState(()=>crypto.randomUUID())
  useEffect(()=>{
    const c = new AbortController()
    Promise.all([pages<Work>('/assignments/'+item.id+'/submissions?',c.signal), grades(c.signal,item.id)])
      .then(([result, history])=>{
        if (!c.signal.aborted) {
          setBatch(result)
          setRecords(history.items)
        }
      })
      .catch(e=>{if (!c.signal.aborted) fail(errorMessage(e))})
    return ()=>c.abort()
  },[item.id,revision])
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (busy) return
    const form=e.currentTarget
    const data=new FormData(form)
    data.set('request_key',key)
    if (!(data.get('file') as File).size) data.delete('file')
    setBusy(true)
    fail('')
    try {
      await api('/student/assignments/'+item.id+'/submissions',{method:'POST',body:data})
      form.reset()
      setKey(crypto.randomUUID())
      setBatch(undefined)
      refresh(n=>n+1)
    } catch(e) { fail(errorMessage(e)) } finally { setBusy(false) }
  }
  return <>
    <p>Nilai maksimal {item.max_score} · {item.late?'Boleh terlambat':'Tidak boleh terlambat'} · {item.resubmit?'Boleh kirim ulang':'Sekali kirim'}</p>
    {error && <p role="alert">{error} <button onClick={()=>{fail('');refresh(n=>n+1)}}>Muat ulang</button></p>}
    {!batch && !error && <p role="status">Memuat pengumpulan…</p>}
    {batch && <>
      {admin && <p>Belum mengumpulkan · {batch.pending.join(', ') || 'Tidak ada'}</p>}
      {!admin && (!batch.items.length || item.resubmit || requested) && <form className="form-stack" onSubmit={submit}>
        <label>Jawaban<textarea rows={4} name="text" maxLength={30000} /></label>
        <label>Tautan pekerjaan<input type="url" name="link" /></label>
        <label>Berkas ({item.extensions} · maks. {item.max_mb} MB)<input type="file" name="file" /></label>
        <button className="button" disabled={busy}>{requested?'Kirim revisi':batch.items.length?'Kirim ulang':'Kumpulkan tugas'}</button>
      </form>}
      <h3>Riwayat pengumpulan</h3>
      {!batch.items.length && <p>Belum ada pengumpulan.</p>}
      {batch.items.map(w=><section className="lesson-note" key={w.id}>
        <strong>{w.name} · Versi {w.version}</strong>
        <p>{time(w.submitted_at)} · {w.late?'Terlambat':'Tepat waktu'}</p>
        <Reading item={w} text={w.text} />
        {records.filter(g => g.submission_id === w.id).map(g => <GradeRecord grade={g} key={g.id} />)}
        {admin && batch.items.find(other => other.student_id === w.student_id)?.id === w.id &&
          <GradeEditor submission={w.id} max={item.max_score} latest={records.find(g => g.submission_id === w.id)}
            reload={() => refresh(n=>n+1)} />}
      </section>)}
    </>}
  </>
}

export function LearningPage({ admin=false, tasks=false }: { admin?: boolean; tasks?: boolean }) {
  const [catalog,setCatalog]=useState<Catalog>()
  const [editing,edit]=useState<{kind:Kind; item?:Item}>()
  const [params] = useSearchParams()
  const [selected,select]=useState<number | undefined>(() => Number(params.get('task')) || undefined)
  const [revision,refresh]=useState(0)
  const [busy,setBusy]=useState(false)
  const [error,fail]=useState('')
  const [notice,notify]=useState('')
  useEffect(()=>{
    const c=new AbortController()
    const load=(kind:Kind)=>pages<Item>('/learning?kind='+kind+'&',c.signal)
    Promise.all([load('chapters'),load('materials'),load('assignments')]).then(([a,b,d])=>{
      if (!c.signal.aborted) setCatalog({chapters:a.items,materials:b.items,assignments:d.items,classes:a.classes})
    }).catch(e=>{if (!c.signal.aborted) fail(errorMessage(e))})
    return ()=>c.abort()
  },[revision])
  async function mutate(path:string,method:string,body?:object,message='Disimpan.') {
    if (busy) return
    setBusy(true);fail('');notify('')
    try {
      await api(path,{method,body})
      edit(undefined);notify(message);refresh(n=>n+1)
    } catch(e) { fail(errorMessage(e)) } finally {setBusy(false)}
  }
  function open(item: Item) {
    select(item.id)
    if (!admin && item.kind==='materials') void mutate('/student/materials/'+item.id+'/progress','PUT',{},'')
  }
  const lessons=catalog?.chapters.flatMap(c=>catalog.materials.filter(m=>m.chapter_id===c.id)) ?? []
  const last=lessons.filter(m=>m.opened).sort((a,b)=>b.opened.localeCompare(a.opened))[0]
  function actions(item: Item) {
    return admin && <div className="lesson-row">
      <small>{item.status==='published'?'Terbit '+time(item.publish_at):item.status==='draft'?'Draf':'Tersembunyi'}</small>
      <button onClick={()=>{edit({kind:item.kind,item});notify('');fail('')}}>Edit</button>
      <button disabled={busy} onClick={()=>{if(window.confirm('Arsipkan '+item.title+' beserta akses ke konten terkait?')) void mutate('/admin/learning/'+item.kind+'/'+item.id,'DELETE',undefined,'Konten diarsipkan.')}}>Arsipkan</button>
    </div>
  }
  function card(item: Item) {
    const index=lessons.indexOf(item)
    return <article className="identity-card form-stack" key={item.id}>
      <div className="lesson-row">
        <button className="lesson-title" aria-expanded={selected===item.id} disabled={busy} onClick={()=>selected===item.id?select(undefined):open(item)}>{item.title}</button>
        <small>{tasks?'Tenggat '+time(item.due_at):(item.required?'Wajib':'Tambahan')+' · '+(admin?item.completed+' siswa selesai':item.completed?'Selesai':'Belum selesai')}</small>
      </div>
      {actions(item)}
      {selected===item.id && <>
        <Reading item={item} text={item.body} />
        {tasks ? <Assignment item={item} admin={admin} /> : !admin && <div className="lesson-row">
          {index>0 && <button disabled={busy} onClick={()=>open(lessons[index-1])}>Sebelumnya</button>}
          {!item.completed && <button className="button" disabled={busy} onClick={()=>mutate('/student/materials/'+item.id+'/progress','PUT',{complete:true},'Materi selesai.')}>Tandai selesai</button>}
          {index+1<lessons.length && <button disabled={busy} onClick={()=>open(lessons[index+1])}>Berikutnya</button>}
        </div>}
      </>}
    </article>
  }
  return <div className="learning form-stack">
    <div className="lesson-row"><h1>{tasks?'Tugas':'Materi'}</h1>
      {admin && !editing && catalog && (tasks?['assignments'] as const:['chapters','materials'] as const).map(kind=>
        <button className="button" key={kind} onClick={()=>{edit({kind});fail('');notify('')}}>Tambah {names[kind]}</button>)}
    </div>
    {error && <p role="alert">{error} {!editing && <button onClick={()=>{fail('');refresh(n=>n+1)}}>Coba lagi</button>}</p>}
    {notice && <p role="status">{notice}</p>}
    {!catalog && !error && <p role="status">Memuat pembelajaran…</p>}
    {catalog && (editing ? <Editor {...editing} busy={busy} catalog={catalog} cancel={()=>{edit(undefined);fail('')}} save={data=>mutate('/admin/learning/'+editing.kind,'POST',data)} /> : <>
      {!tasks && last && <button onClick={()=>open(last)}>Lanjutkan · {last.title}</button>}
      {!(tasks?catalog.assignments:catalog.chapters).length && <p className="identity-card">Belum ada {tasks?'tugas':'bab'} yang tersedia.</p>}
      {tasks ? catalog.assignments.map(card) : catalog.chapters.map((c,i)=>{
        const items=lessons.filter(m=>m.chapter_id===c.id)
        const required=items.filter(m=>m.required)
        const percent=required.length?Math.round(100*required.filter(m=>m.completed).length/required.length)+'%':'—'
        return <section className="lesson-note form-stack" key={c.id}>
          <div className="lesson-row"><small>BAB {i+1}</small><h2>{c.title}</h2>{!admin && <strong>Progres {percent}</strong>}</div>
          {actions(c)}<Reading item={c} text={c.body} />
          {items.length?items.map(card):<p>Belum ada materi.</p>}
        </section>
      })}
    </>)}
  </div>
}
