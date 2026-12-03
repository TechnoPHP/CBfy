/**
 * Reads `#token=...` (invitation / password reset links) from the address once and removes it
 * from the address bar and the history entry. The token is in the fragment so it never reaches
 * the server's access logs or the Referer header.
 */
export function readTokenFromHash(): string {
  const match = /(?:^#|&)token=([^&]+)/.exec(window.location.hash)
  if (match?.[1] === undefined) return ''
  window.history.replaceState(null, '', window.location.pathname + window.location.search)
  return decodeURIComponent(match[1])
}
