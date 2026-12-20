import {useEffect,useRef,useState} from 'react'
import {Link} from 'react-router'
import {api,errorMessage} from '../../lib/api'
import {useResource} from '../../lib/useResource'
import {display} from '../academic/model'
import type {StudentList} from '../students/types'
import type {ClassSummary,Resource} from '../identity/types'

const kinds={students:'Siswa',assignments:'Tugas',grades:'Nilai',materials:'Materi',attendance:'Presensi',progress:'Progres'}
const states={queued:'Dalam antrean',processing:'Diproses',completed:'Selesai',failed:'Gagal',expired:'Kedaluwarsa'}
type Job={id:number;kind:keyof typeof kinds;format:string;status:keyof typeof states;created_at:string;expires_at?:string;error?:string}
type Row={row:number;name:string;email:string;student_number:string;class:string;errors:string[];status:'ready'|'created'|'invalid'}

export function ImportPage(){
  const [file,select]=useState<File>()
  const [rows,set]=useState<Row[]>()
  const [error,fail]=useState('')
  const [busy,lock]=useState(false)
  async function upload(apply:boolean){
    if(!file||busy)return
    const body=new FormData()
    body.set('file',file);body.set('apply',apply?'1':'0')
    lock(true);fail('')
    try {set((await api<{items:Row[]}>('/admin/students/import',{method:'POST',body})).items)}
    catch(e){fail(errorMessage(e))}finally{lock(false)}
  }
  return <div className="form-stack">
    <Link to="/admin/students">Kembali ke siswa</Link><h1>Impor siswa</h1>
    <section className="identity-card form-stack">
      <p>Gunakan lembar pertama tanpa rumus. Isi nama dan email. Nomor siswa dan nama kelas yang sudah terdaftar bersifat opsional.</p>
      <a download="siswa.csv" href="data:text/csv;charset=utf-8,name%2Cemail%2Cstudent_number%2Cclass%0D%0A">Unduh template CSV</a>
      <label>Berkas CSV atau XLSX · maksimal 500 siswa dan 2 MiB<input type="file" accept=".csv,.xlsx" disabled={busy} onChange={e=>{select(e.target.files?.[0]);set(undefined);fail('')}}/></label>
      <button className="button" disabled={!file||busy} onClick={()=>upload(false)}>Pratinjau</button>
      {busy&&<p role="status">Memproses berkas…</p>}{error&&<p role="alert">{error}</p>}
    </section>
    {rows && <><p role="status">{rows.length} baris · {rows.filter(r=>r.status==='created').length} akun dibuat · {rows.filter(r=>r.status==='invalid').length} tidak valid</p>
    {rows.length>0 && rows.every(r=>r.status==='ready') && <button className="button" disabled={busy} onClick={()=>upload(true)}>Buat akun dan kirim tautan</button>}
    {rows.map(r=><article className="identity-card" key={r.row}>
      <strong>Baris {r.row} · {r.name}</strong><p>{[r.email,r.student_number,r.class].filter(Boolean).join(' · ')}</p>
      <small>{{ready:'Siap',created:'Dibuat',invalid:'Tidak valid'}[r.status]} {r.errors.join(' ')}</small>
    </article>)}</>}
  </div>
}

function ChapterFilter(){
  const [items,set]=useState<{id:number;title:string}[]>([])
  const [error,fail]=useState('')
  useEffect(()=>{
    const controller=new AbortController()
    async function load(){
      const rows:{id:number;title:string}[]=[]
      for(let page=1;;page++){
        const result=await api<{items:typeof rows;more:boolean}>('/learning?kind=chapters&page='+page,{signal:controller.signal})
        rows.push(...result.items)
        if(!result.more)break
      }
      if(!controller.signal.aborted)set(rows)
    }
    void load().catch(e=>{if(!controller.signal.aborted)fail(errorMessage(e))})
    return ()=>controller.abort()
  },[])
  return <label>Bab<select name="chapter_id"><option value="">Semua bab</option>
    {items.map(c=><option key={c.id} value={c.id}>{c.title}</option>)}</select>{error&&<span role="alert">{error}</span>}</label>
}

function Filters({kind}:{kind:string}){
  const groups=useResource<Resource<ClassSummary[]>>('/admin/classes').data
  const [term,set]=useState('')
  const students=useResource<StudentList>('/admin/students?q='+encodeURIComponent(term)).data
  return <>
    <label>Kelas<select name="class_id"><option value="">Semua kelas</option>
      {groups.status==='ready'&&groups.value.data.map(c=><option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
    <label>Cari nama atau email<input type="search" onChange={e=>set(e.target.value)} maxLength={100}/></label>
    <label>Siswa<select name="student_id" required={!!term}><option value="">{term?'Pilih siswa':'Semua siswa'}</option>
      {students.status==='ready'&&students.value.data.map(s=><option key={s.id} value={s.id}>{s.name} · {s.email}</option>)}</select></label>
    {!['students','attendance'].includes(kind)&&<ChapterFilter/>}
    {kind!=='progress'&&<><label>Dari tanggal<input type="date" name="from"/></label><label>Sampai tanggal<input type="date" name="to"/></label></>}
    {[groups,students].some(x=>x.status==='error')&&<p role="alert">Sebagian filter gagal dimuat. Muat ulang halaman.</p>}
  </>
}

export function ReportsPage(){
  const [page,move]=useState(1)
  const [kind,choose]=useState('students')
  const [busy,lock]=useState(false)
  const [error,fail]=useState('')
  const key=useRef('')
  const {data,reload}=useResource<{items:Job[];more:boolean}>('/admin/reports?page='+page)
  useEffect(()=>{
    if(data.status==='ready'&&data.value.items.some(j=>['queued','processing'].includes(j.status))){
      const timer=setTimeout(reload,3000)
      return ()=>clearTimeout(timer)
    }
  },[data,reload])
  async function submit(form?:FormData,id?:number){
    if(busy)return
    lock(true);fail('')
    try {
      if(form){
        key.current ||= crypto.randomUUID()
        const fields=Object.fromEntries([...form].filter(([,v])=>v!==''))
        await api('/admin/reports',{method:'POST',body:{...fields,request_key:key.current}})
        key.current='';move(1)
      }else await api('/admin/reports/'+id+'/retry',{method:'POST'})
      reload()
    }catch(e){fail(errorMessage(e))}finally{lock(false)}
  }
  return <div className="learning form-stack"><h1>Laporan</h1>
    <form className="identity-card form-stack" onChange={()=>{key.current=''}} onSubmit={e=>{e.preventDefault();void submit(new FormData(e.currentTarget))}}>
      <div className="lesson-grid">
        <label>Jenis laporan<select name="kind" onChange={e=>choose(e.target.value)}>{Object.entries(kinds).map(([k,v])=><option key={k} value={k}>{v}</option>)}</select></label>
        <label>Format<select name="format"><option value="csv">CSV</option><option value="xlsx">Excel (.xlsx)</option></select></label>
        <Filters kind={kind}/>
      </div>
      <button className="button" disabled={busy}>Buat laporan</button>
    </form>
    {error&&<p role="alert">{error}</p>}
    <h2>Riwayat laporan</h2>
    {data.status==='loading'?<p role="status">Memuat laporan…</p>:data.status==='error'?<p role="alert">{data.message} <button onClick={reload}>Coba lagi</button></p>:<>
      {!data.value.items.length&&<p>Belum ada laporan.</p>}
      {data.value.items.map(j=><article className="identity-card lesson-row" key={j.id}>
        <div><strong>{kinds[j.kind]} · {j.format.toUpperCase()} · {states[j.status]}</strong><p>{display(j.created_at)} {j.error}</p></div>
        {j.status==='completed'&&<div><a href={'/api/v1/admin/reports/'+j.id+'/download'}>Unduh {j.format.toUpperCase()}</a>{j.expires_at&&<p>Berlaku hingga {display(j.expires_at)}</p>}</div>}
        {j.status==='failed'&&<button disabled={busy} onClick={()=>submit(undefined,j.id)}>Coba lagi</button>}
      </article>)}
      <div className="lesson-row"><button disabled={page===1} onClick={()=>move(page-1)}>Sebelumnya</button>Halaman {page}<button disabled={!data.value.more} onClick={()=>move(page+1)}>Berikutnya</button></div>
    </>}
  </div>
}
