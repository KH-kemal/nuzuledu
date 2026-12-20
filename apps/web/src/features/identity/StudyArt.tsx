export function StudyArt() {
  return <svg viewBox="0 0 520 310" className="study-art" aria-hidden="true">
    <defs>
      <linearGradient id="panel" x2=".8" y2="1"><stop stopColor="#c3a5ff" stopOpacity=".48"/><stop offset="1" stopColor="#8b5af9" stopOpacity=".24"/></linearGradient>
      <linearGradient id="paper" x2="1" y2=".6"><stop stopColor="#dac5ff"/><stop offset="1" stopColor="#9360f1"/></linearGradient>
      <linearGradient id="area" x2="0" y2="1"><stop stopColor="#efe6ff" stopOpacity=".6"/><stop offset="1" stopColor="#fff" stopOpacity="0"/></linearGradient>
    </defs>
    <g fill="url(#panel)" stroke="#dacaff" strokeOpacity=".52">
      <rect x="76" y="44" width="360" height="220" rx="15"/>
      <path d="M76 73H436M164 73V264" fill="none"/>
      <rect x="180" y="88" width="166" height="82" rx="9"/>
      <rect x="180" y="180" width="99" height="70" rx="9"/>
      <rect x="289" y="180" width="132" height="70" rx="9"/>
    </g>
    {['#ff898e','#ffc774','#6adca8'].map((c,i)=><circle key={c} fill={c} cx={92+i*13} cy="59" r="4"/>)}
    <rect x="86" y="89" width="68" height="16" rx="4" fill="#c29aff"/>
    <g stroke="#e4dbff" strokeLinecap="round" strokeWidth="5" opacity=".55">
      <path d="M91 120h4m11 0h35m-50 21h4m11 0h22m-37 21h4m11 0h37m-52 21h4m11 0h30M194 101h56M195 193h30M302 194h44m-44 16h6m9 0h41m-56 15h6m9 0h30"/>
    </g>
    <path d="M191 135Q212 162 225 136T254 132T281 123T309 121T336 108V165H191Z" fill="url(#area)"/>
    <path d="M191 135Q212 162 225 136T254 132T281 123T309 121T336 108" fill="none" stroke="#f0e7ff" strokeWidth="2.6"/>
    {[17,29,39,24,45].map((h,i)=><rect key={i} x={194+15*i} y={242-h} width="8" height={h} fill="url(#paper)" rx="2"/>)}
    <g fill="#8252c2" stroke="#c4a8fa"><rect x="358" y="14" width="118" height="89" rx="9"/><rect x="23" y="202" width="128" height="43" rx="9"/><rect x="365" y="125" width="134" height="44" rx="9"/></g>
    <path d="M377 87A40 40 0 0 1 457 87" fill="none" stroke="#ad87ed" strokeWidth="11"/>
    <path d="M377 87A40 40 0 0 1 443 57" fill="none" stroke="#e8d6ff" strokeWidth="11"/>
    <path d="M413 80L446 59L422 87Q410 94 413 80" fill="#f3eaff"/>
    <g strokeLinecap="round" strokeWidth="5" stroke="#d3b8ff"><path d="M374 28h47M70 218h63m-63 12h33m306-89h73m-73 12h43"/></g>
    {[[45,223],[387,147]].map(([x,y],i)=><g key={x} transform={'translate('+x+' '+y+')'}>
      <circle r="14" fill={i?'#f5c999':'#d2e8ff'}/><path d="M-9 9Q0-5 9 9Q0 17-9 9" fill={i?'#3d78af':'#f58840'}/>
      <circle cy="-3" r="7" fill={i?'#ffdebf':'#b86f48'}/><path d="M-7-1Q-10-12 0-11Q9-11 7-1L1-7Z" fill="#362456"/>
    </g>)}
    <g transform="translate(394 191) rotate(17)">
      <rect x="5" y="3" width="77" height="92" rx="6" fill="#503497"/><rect x="3" y="1" width="76" height="91" rx="7" fill="#f5efff"/>
      <rect width="75" height="87" rx="6" fill="url(#paper)"/><path d="M62 0V87" stroke="#6031bd" strokeWidth="5"/>
      <rect x="16" y="15" width="33" height="16" rx="2" fill="#ede5ff"/>
      {Array.from({length:7},(_,i)=><path key={i} d={'M-4 '+(10+i*11)+'h10'} stroke="#46208b" strokeWidth="4" strokeLinecap="round"/>)}
      <path d="M78 12v12" stroke="#ff9081" strokeWidth="5"/><path d="M78 27v12" stroke="#61d8fa" strokeWidth="5"/>
    </g>
  </svg>
}
