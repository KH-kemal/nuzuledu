export type Site = { name: string; logo?: string; subject?: string; teacher?: string }

export function Brand({site}: {site?:Site}) {
  const name = site?.name || 'NuzulEdu'
  return <>
    <img className="brand-mark" width="50" height="40" src={site?.logo || new URL('../../nuzul.svg', import.meta.url).href} alt="" />
    <span>{name === 'NuzulEdu' ? <>Nuzul<b>Edu</b></> : name}</span>
  </>
}
