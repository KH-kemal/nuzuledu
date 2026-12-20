import { Bell, Moon, Search, Sun, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { api, errorMessage } from '../lib/api'
import { useResource } from '../lib/useResource'
import { useSession } from '../features/identity/Session'
import { Notices } from '../features/overview/Overview'
import type { Profile } from '../features/identity/types'

const names = {materials:'Materi',assignments:'Tugas',students:'Siswa',announcements:'Pengumuman'}
type Match = {id:number;kind:keyof typeof names;title:string}

function Results({query,base,close}:{query:string;base:string;close:()=>void}) {
  const {data}=useResource<{items:Match[]}>('/search?q='+encodeURIComponent(query))
  return <div className="find-results">
    {data.status==='loading'?'Mencari…':data.status==='error'?data.message:!data.value.items.length?'Tidak ada hasil.':
      data.value.items.map(m=><Link key={m.kind+m.id} onClick={close} to={base+m.kind+(m.kind==='students'?'/':'?task=')+m.id}>
        <small>{names[m.kind]}</small>{m.title}</Link>)}
  </div>
}

export function Tools({profile}:{profile:Profile}) {
  const drawer = useRef<HTMLDialogElement>(null)
  const [drawerOpen,setDrawerOpen]=useState(false)
  const [q,change]=useState('')
  const [query,search]=useState('')
  const [open,toggle]=useState(false)
  const [busy,lock]=useState(false)
  const [error,fail]=useState('')
  const {setProfile}=useSession()
  const notices=useResource<{unread:number}>('/notifications')
  const base='/'+profile.role+'/'
  useEffect(()=>{
    const timer=setTimeout(()=>search(q.trim()),350)
    return ()=>clearTimeout(timer)
  },[q])
  useEffect(()=>{
    window.addEventListener('notice-change',notices.reload)
    return ()=>window.removeEventListener('notice-change',notices.reload)
  },[notices.reload])
  async function apply(theme:Profile['theme']) {
    lock(true);fail('')
    try {
      await api('/me/preferences',{method:'PATCH',body:{theme,reduced_motion:profile.reduced_motion}})
      setProfile({...profile,theme})
    } catch(e){fail(errorMessage(e))} finally {lock(false)}
  }
  return <>
    <div className="find" onBlur={e=>{if(!e.currentTarget.contains(e.relatedTarget))toggle(false)}} onKeyDown={e=>{if(e.key==='Escape')toggle(false)}}>
      <Search size={18}/><input type="search" aria-label="Pencarian global" placeholder={profile.role==='admin'?'Cari materi, tugas, siswa…':'Cari materi, tugas…'} value={q} maxLength={80} onFocus={()=>toggle(true)} onChange={e=>{change(e.target.value);toggle(true)}}/>
      {open && query.length>=2 && query===q.trim() && <Results base={base} query={query} close={()=>{change('');toggle(false)}}/>}
    </div>
    <div className="themes">{(['dark','light'] as const).map(theme=><button key={theme} disabled={busy} className="icon-button" aria-label={theme==='dark'?'Tema gelap':'Tema terang'} aria-pressed={theme===profile.theme} onClick={()=>apply(theme)}>{theme==='dark'?<Moon size={17}/>:<Sun size={18}/>}</button>)}</div>
    {error && <span role="alert">{error}</span>}
    <button type="button" className="icon-button bell" aria-label="Buka notifikasi" aria-haspopup="dialog" onClick={()=>{setDrawerOpen(true);drawer.current?.showModal()}}><Bell size={20}/>{notices.data.status==='ready' && notices.data.value.unread>0 && <i/>}</button>
    <dialog ref={drawer} className="notice-drawer" aria-label="Pemberitahuan" onClose={()=>setDrawerOpen(false)} onClick={e=>{if(e.target===e.currentTarget)drawer.current?.close()}}>
      <div className="notice-panel">
        <header><strong>Pemberitahuan</strong><button className="icon-button" aria-label="Tutup pemberitahuan" onClick={()=>drawer.current?.close()}><X size={20}/></button></header>
        {drawerOpen && <Notices drawerRole={profile.role} close={()=>drawer.current?.close()}/>}
      </div>
    </dialog>
  </>
}
