import { useState } from 'react'
import {Book, CircleAlert, ClipboardList, FileText, Megaphone, Upload, Users, ChartColumn, UserCheck} from 'lucide-react'
import { Link, useOutletContext } from 'react-router'
import { api, errorMessage } from '../../lib/api'
import { useResource } from '../../lib/useResource'
import type { Profile, ClassSummary, Resource } from '../identity/types'
import { display, wib } from '../academic/model'
import './overview.css'

type Metric = 'progress' | 'submission' | 'punctuality' | 'attendance' | 'average'
const metrics: Record<Metric,string> = {progress:'Materi wajib',submission:'Pengumpulan',punctuality:'Tepat waktu',attendance:'Kehadiran',average:'Rata-rata'}
type Stats = {
  id:number; name:string; completed:number; required:number; submitted:number; tasks:number
  timely:number; sessions:number; present:number; graded:number; last:string|null
  metrics:Record<Metric,number|null>|null
}
type Item = {id:number; title:string; due_at?:string; start_at?:string; publish_at?:string; name?:string; submitted_at?:string; assignment_id?:number}
type Dashboard = {
  stats:Stats; students:number; active:number; tasks:number; materials:number; ungraded:number; graded:number
  lessons:Item[]; deadlines:Item[]; announcements:Item[]; upcoming:Item[]; recent:Item[]; resume?:Item
  grades?:{title:string; score:number|null; max_score:number; published_at:string; revision:boolean}[]
}

function Bars({ row, admin=false }: { row:Stats; admin?:boolean }) {
  const values = row.metrics
  if (!values) return <p role="alert">Statistik sementara tidak tersedia.</p>
  return <div className="metric-bars">{(Object.keys(metrics) as Metric[]).map(k=>{
    if (admin && k!=='attendance' && k!=='punctuality') return null
    const value=values[k]
    return <label key={k}>{metrics[k]} <b>{value==null?'—':value+(k==='average'?'':'%')}</b>
      {value!=null && <progress value={value} max={100} />}
    </label>
  })}</div>
}

function Loading({ data, reload }: {data:{status:string;message?:string};reload:()=>void}) {
  return data.status==='loading' ? <p role="status">Memuat data…</p> :
    <p role="alert">{data.message} <button className="button" onClick={reload}>Coba lagi</button></p>
}

function Groups() {
  const {data,reload}=useResource<Resource<ClassSummary[]>>('/admin/classes')
  if(data.status!=='ready') return <Loading data={data} reload={reload}/>
  const groups=data.value.data
  const max=Math.max(1,...groups.map(g=>g.students_count??0))
  return <div className="metric-bars">{groups.slice(0,3).map(g=><label key={g.id}>{g.name}
    {g.students_count!=null && <><b>{g.students_count} siswa</b><progress value={g.students_count} max={max}/></>}</label>)}</div>
}

export function DashboardSummary() {
  const {role}=useOutletContext<Profile>()
  const {data,reload}=useResource<Dashboard>('/dashboard')
  if(data.status!=='ready') return <Loading data={data} reload={reload}/>
  const d=data.value
  const admin=role==='admin'
  const base='/'+role+'/'
  const cards: [string,string,string][] = admin ? [
    ['Siswa aktif',d.active+' / '+d.students,'students'],['Materi terbit',String(d.materials),'materials'],
    ['Tugas terbit',String(d.tasks),'assignments'],['Belum diperiksa',String(d.ungraded),'assignments'],
  ] : [
    ['Materi wajib selesai',d.stats.completed+' / '+d.stats.required,'materials'],
    ['Tugas tersisa',String(d.tasks-d.stats.submitted),'assignments'],
    ['Rata-rata',String(d.stats.metrics?.average??'—'),'grades'],['Kehadiran',d.stats.present+' / '+d.stats.sessions,'attendance'],
  ]
  function list(title:string, rows:Item[], path:string) {
    const Icon=path==='materials'?FileText:path==='announcements'?Megaphone:Upload
    return <section className="identity-card form-stack"><div className="summary-heading"><h2>{title}</h2>
      {['Materi terbaru','Belum selesai','Pengumuman terbaru','Pengumpulan terbaru'].includes(title)&&<Icon size={40} aria-hidden="true"/>}</div>
      {admin && path==='schedules' && <Groups/>}
      {!rows.length && <p className="subtle-text">{path==='schedules'?'Belum ada jadwal.':'Belum ada data.'}</p>}
      {rows.slice(0,3).map(i=>{
        const date=i.start_at??i.publish_at??i.due_at??i.submitted_at
        return <Link className="overview-row" key={i.id} to={base+path+'?task='+(i.assignment_id??i.id)}>
          {i.name && i.name+' · '}{i.title}{date && <small>{display(date)}</small>}</Link>
      })}
      {rows.length>3 && <Link to={base+path}>Lihat semua →</Link>}
    </section>
  }
  return <div className="overview form-stack">
    <div className="overview-cards">{cards.map(([title,value,path],i)=>{
      const Icon=(admin?[Users,Book,ClipboardList,CircleAlert]:[Book,ClipboardList,ChartColumn,UserCheck])[i]
      const [count,total]=value.split(' / ')
      return <Link key={path+title} className="identity-card" to={base+path}>
        <Icon size={44} aria-hidden="true"/><div>{title}<strong>{count}{total && <span> / {total}</span>}</strong>
        <small>{(admin?['Siswa terdaftar','Total materi','Total tugas','Menunggu koreksi']:['Total wajib','Belum dikumpulkan','Nilai terbit','Total pertemuan'])[i]}</small></div></Link>
    })}</div>
    {d.resume && <Link className="button" to={base+'materials?task='+d.resume.id}>Lanjutkan · {d.resume.title}</Link>}
    <div className="overview-grid">
      <section className="identity-card form-stack"><h2>{admin?'Statistik kelas':'Progres saya'}</h2>
        {admin && <p>{d.stats.submitted} pengumpulan · {d.graded} sudah diperiksa</p>}
        <div className="ring-row">
          {admin && <div className="ring" role="img" aria-label={d.graded+' diperiksa, '+d.ungraded+' menunggu'} style={{background:'conic-gradient(var(--primary) '+100*d.graded/Math.max(1,d.graded+d.ungraded)+'%, var(--border) 0)'}}/>}
          <Bars row={d.stats} admin={admin}/>
        </div>
        {!d.stats.metrics && <button className="button" onClick={reload}>Coba lagi</button>}
        <Link to={base+(admin?'monitoring':'progress')}>Lihat rincian progres →</Link>
      </section>
      {list(admin?'Tenggat tugas':'Belum dikumpulkan',d.deadlines,'assignments')}
      {list(admin?'Jadwal terdekat & kelas':'Jadwal terdekat',d.upcoming,'schedules')}
      {list(admin?'Materi terbaru':'Belum selesai',d.lessons,'materials')}

      {admin ? list('Pengumpulan terbaru',d.recent,'assignments') :
        <section className="identity-card form-stack"><h2>Nilai terbaru</h2>
          {!d.grades?.length && <p>Belum ada nilai.</p>}
          {d.grades?.map(g=><Link key={g.title+g.published_at} to={base+'grades'}>{g.title} · {g.score===null?'Revisi':g.score+' / '+g.max_score}</Link>)}
        </section>}
    </div>
  </div>
}

function Pager({page,more,set}:{page:number;more:boolean;set:(page:number)=>void}) {
  return page===1 && !more ? null : <div className="lesson-row">
    <button disabled={page===1} onClick={()=>set(page-1)}>Sebelumnya</button>Halaman {page}
    <button disabled={!more} onClick={()=>set(page+1)}>Berikutnya</button></div>
}

export function Monitoring() {
  const {role}=useOutletContext<Profile>()
  const admin=role==='admin'
  const [filters,set]=useState('')
  const [page,move]=useState(1)
  const {data,reload}=useResource<{items:Stats[];more:boolean;chapters:Item[]}>('/monitoring?page='+page+filters)
  const groups=useResource<Resource<ClassSummary[]>>(admin?'/admin/classes':'/me')
  return <div className="learning form-stack"><h1>{admin?'Monitoring':'Progres saya'}</h1>
    <form className="form-stack identity-card" onSubmit={e=>{
      e.preventDefault()
      const params=new URLSearchParams()
      new FormData(e.currentTarget).forEach((v,k)=>{if(v)params.set(k,String(v))})
      move(1);set('&'+params.toString())
    }}>
      <div className="lesson-grid">
        {admin && <><label>Nama siswa<input name="q" /></label>
          <label>Kelas<select name="class_id"><option value="">Semua kelas</option>
            {groups.data.status==='ready' && groups.data.value.data.map(c=><option key={c.id} value={c.id}>{c.name}</option>)}
          </select></label></>}
        <label>Bab<select name="chapter_id"><option value="">Semua bab</option>
          {data.status==='ready' && data.value.chapters.map(c=><option key={c.id} value={c.id}>{c.title}</option>)}
        </select></label>
      </div><button className="button">Terapkan filter</button>
    </form>
    {data.status!=='ready'?<Loading data={data} reload={reload}/>:<>
      {!data.value.items.length && <p>Tidak ada siswa yang sesuai.</p>}
      {data.value.items.map(row=><article key={row.id} className="identity-card form-stack">
        <h2>{row.name}</h2>
        <p>Materi wajib {row.completed}/{row.required} · Tugas {row.submitted}/{row.tasks} · Dinilai {row.graded}/{row.tasks} · Hadir {row.present}/{row.sessions}</p>
        <Bars row={row}/>
        {!row.metrics && <button onClick={reload}>Coba lagi</button>}
        <small>Aktivitas terakhir · {row.last?display(row.last):'—'}</small>
      </article>)}
      <Pager page={page} more={data.value.more} set={move}/>
    </>}
  </div>
}

const types: Record<string,string> = { schedules:'Jadwal', assignments:'Tugas', materials:'Materi', attendance:'Presensi', announcements:'Pengumuman', grades:'Nilai', submissions:'Pengumpulan', reminders:'Pengingat' }
type Event = {key:string; category:string; kind:string; title:string; id:number; at:string; read:boolean}

function EventLink({event,drawerRole,close}:{event:Event;drawerRole?:Profile["role"];close?:()=>void}) {
  const context=useOutletContext<Profile>()
  const role=drawerRole ?? context?.role
  return <Link onClick={close} className="overview-row" to={'/'+role+'/'+event.kind+'?task='+event.id}>
    <small>{types[event.category]} · {display(event.at)}</small>{event.title}</Link>
}
export function Calendar() {
  const [date,choose]=useState(()=>new Date(Date.now()+25200000).toISOString().slice(0,10))
  const [mode,view]=useState('month')
  const [kind,filter]=useState('')
  const start=new Date(date+'T00:00:00Z')
  if(mode==='month')start.setUTCDate(1)
  if(mode==='week')start.setUTCDate(start.getUTCDate()-(start.getUTCDay()+6)%7)
  const end=new Date(start)
  if(mode==='month')end.setUTCMonth(end.getUTCMonth()+1,0)
  if(mode==='week')end.setUTCDate(end.getUTCDate()+6)
  const iso=(d:Date)=>d.toISOString().slice(0,10)
  const {data,reload}=useResource<{items:Event[]}>('/calendar?from='+iso(start)+'&to='+iso(end)+'&kind='+kind)
  const days=Array.from({length:1+(end.getTime()-start.getTime())/86400000},(_,i)=>iso(new Date(start.getTime()+i*86400000)))
  function shift(n:number) {
    const next=new Date(start)
    if(mode==='month')next.setUTCMonth(next.getUTCMonth()+n)
    else next.setUTCDate(next.getUTCDate()+n*days.length)
    choose(iso(next))
  }
  return <div className="learning form-stack"><h1>Kalender</h1>
    <div className="lesson-grid"><label>Tanggal (WIB)<input type="date" value={date} onChange={e=>{if(e.target.value)choose(e.target.value)}} /></label>
      <label>Tampilan<select value={mode} onChange={e=>view(e.target.value)}><option value="month">Bulanan</option><option value="week">Mingguan</option><option value="day">Harian</option></select></label>
      <label>Kategori<select value={kind} onChange={e=>filter(e.target.value)}><option value="">Semua</option>
        {Object.entries(types).slice(0,5).map(([k,v])=><option key={k} value={k}>{v}</option>)}</select></label></div>
    <div className="lesson-row"><button onClick={()=>shift(-1)}>Sebelumnya</button><button onClick={()=>shift(1)}>Berikutnya</button></div>
    {data.status!=='ready'?<Loading data={data} reload={reload}/>:<>
      {!data.value.items.length && <p>Belum ada agenda pada periode ini.</p>}
      <div className={'calendar '+mode}>{days.map((day,i)=><section className="identity-card" key={day} style={i===0&&mode==='month'?{gridColumnStart:1+(start.getUTCDay()+6)%7}:undefined}>
        <strong>{new Date(day).toLocaleDateString('id-ID',{weekday:'short',day:'numeric',month:'short',timeZone:'UTC'})}</strong>
        {data.value.items.filter(event=>wib(event.at).startsWith(day)).map(event=><EventLink key={event.key} event={event}/>)}
      </section>)}</div>
    </>}
  </div>
}

export function Notices({drawerRole,close}:{drawerRole?:Profile["role"];close?:()=>void}={}) {
  const [category,selectCategory]=useState('')
  const [page,move]=useState(1)
  const [error,fail]=useState('')
  const [busy,lock]=useState(false)
  const [info,notify]=useState('')
  const {data,reload}=useResource<{items:Event[];more:boolean;unread:number;muted:string[]}>('/notifications?page='+page)
  async function save(body:object, preferences=false) {
    if(busy)return
    lock(true);fail('');notify('')
    try {
      await api('/notifications/'+(preferences?'preferences':'read'),{method:preferences?'PATCH':'POST',body})
      if(preferences)move(1)
      window.dispatchEvent(new Event('notice-change'))
      notify(preferences?'Preferensi disimpan.':'Status baca diperbarui.')
      reload()
    } catch(e) {fail(errorMessage(e))} finally {lock(false)}
  }
  if(data.status!=='ready')return <Loading data={data} reload={reload}/>
  const d=data.value
  return <div className="learning form-stack">{!drawerRole && <h1>Notifikasi</h1>}
    {drawerRole && <label>Kategori<select value={category} onChange={e=>selectCategory(e.target.value)}><option value="">Semua</option>{Object.entries(types).map(([key,title])=><option key={key} value={key}>{title}</option>)}</select></label>}
    {error && <p role="alert">{error}</p>}{info && <p role="status">{info}</p>}
    <div className="lesson-row"><strong>{d.unread} belum dibaca</strong>
      <button disabled={busy||!d.unread} onClick={()=>save({all:true})}>Tandai semua dibaca</button></div>
    <details className="identity-card"><summary>Preferensi notifikasi</summary>
      <form className="form-stack" onSubmit={e=>{
        e.preventDefault()
        const on=new FormData(e.currentTarget)
        void save({muted:Object.keys(types).filter(k=>!on.has(k))},true)
      }}>
        {Object.entries(types).map(([key,title])=><label key={key}><input type="checkbox" name={key} defaultChecked={!d.muted.includes(key)}/>{title}</label>)}
        <button className="button" disabled={busy}>Simpan preferensi</button>
      </form>
    </details>
    {!d.items.some(event=>!category||event.category===category)&&<p>Belum ada notifikasi pada halaman ini.</p>}
    {d.items.filter(event=>!category||event.category===category).map(event=><article className="identity-card lesson-row" data-unread={!event.read} key={event.key}>
      <EventLink event={event} drawerRole={drawerRole} close={close}/>
      {event.read?<small>Dibaca</small>:<button disabled={busy} onClick={()=>save({key:event.key})}>Tandai dibaca</button>}
    </article>)}
    <Pager page={page} more={d.more} set={move}/>
  </div>
}
