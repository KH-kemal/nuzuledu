export function PasswordFields() {
  return (
    <>
      <label>Password baru <input name="password" type="password" minLength={12} autoComplete="new-password" aria-describedby="password-hint" required /></label>
      <p className="subtle-text field-hint" id="password-hint">Gunakan minimal 12 karakter.</p>
      <label>Konfirmasi password <input name="password_confirmation" type="password" minLength={12} autoComplete="new-password" required /></label>
    </>
  )
}
