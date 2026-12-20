import { useEffect, useRef } from 'react'

export function ConfirmDialog({ title, message, busy, confirmLabel = 'Arsipkan', onConfirm, onClose }: {
  title: string; message: string; busy: boolean; confirmLabel?: string; onConfirm: () => void; onClose: () => void
}) {
  const dialog = useRef<HTMLDialogElement>(null)
  useEffect(() => {
    const element = dialog.current
    if (element && !element.open) element.showModal()
    return () => { if (element?.open) element.close() }
  }, [])
  return (
    <dialog ref={dialog} className="identity-dialog identity-card" aria-labelledby="confirm-title"
      onCancel={(event) => { event.preventDefault(); if (!busy) onClose() }}>
      <div className="form-stack">
        <h2 id="confirm-title">{title}</h2>
        <p>{message}</p>
        <div className="form-actions">
          <button type="button" className="button secondary" disabled={busy} autoFocus onClick={onClose}>Batal</button>
          <button type="button" className="button danger" disabled={busy} onClick={onConfirm}>{busy ? 'Memproses…' : confirmLabel}</button>
        </div>
      </div>
    </dialog>
  )
}
