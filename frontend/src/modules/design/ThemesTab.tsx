import { useState } from 'react'
import type { DesignContext } from './DesignPage'
import { deleteStoreTheme, previewUrl, updateStoreTheme, type Theme } from './api'
import { ThemeEditor } from './ThemeEditor'
import { ThemeMockup } from './ThemeMockup'

/**
 * Theme cards (platform themes the draft's layout offers, and the store's own themes), each with
 * a mini mock-up and a readability badge; Preview opens the full try-on with the draft layout.
 */
export function ThemesTab(context: DesignContext) {
  const { library, draft, canManage, busy, change, run, tryOn } = context
  const [editing, setEditing] = useState<Theme | null>(null)
  const layout = library.layouts.find((l) => l.code === draft.layout_code)
  const offered = new Set(layout?.theme_codes ?? [])
  const platform = library.themes.filter((t) => offered.has(t.ref))
  const own = library.store_themes.filter((t) => offered.has(t.base_theme ?? ''))
  const hidden = library.store_themes.length - own.length

  if (editing !== null) {
    return <ThemeEditor {...context} theme={editing} onDone={() => setEditing(null)} />
  }

  const card = (theme: Theme) => {
    const inDraft = draft.theme.source === theme.source && draft.theme.ref === theme.ref
    const src = previewUrl(draft.layout_code, theme)
    const use = () => change({ theme: { source: theme.source, ref: theme.ref } }, `${theme.name} theme chosen for the draft.`)
    return (
      <div className="col-sm-6 col-xl-4" key={`${theme.source}:${theme.ref}`}>
        <div className={`card h-100 ${inDraft ? 'border-primary border-2' : ''}`}>
          <div className="p-2">
            <ThemeMockup tokens={theme.tokens} name={theme.name} />
          </div>
          <div className="card-body pt-1">
            <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
              <h3 className="h6 mb-0">{theme.name}</h3>
              {inDraft ? <span className="badge text-bg-primary">{draft.theme.customised ? 'In draft (customised)' : 'In draft'}</span> : null}
              {theme.contrast_warnings.length === 0 ? (
                <span className="badge text-bg-light border" title="All text passes WCAG AA contrast">
                  Easy to read
                </span>
              ) : (
                <span className="badge text-bg-warning" title={theme.contrast_warnings.map((w) => w.label).join(', ')}>
                  {theme.contrast_warnings.length} readability warning{theme.contrast_warnings.length > 1 ? 's' : ''}
                </span>
              )}
            </div>
            {theme.description ? <p className="small text-body-secondary mb-2">{theme.description}</p> : null}
            {theme.source === 'store' ? <p className="small text-body-secondary mb-2">Your theme, based on {library.themes.find((t) => t.ref === theme.base_theme)?.name ?? theme.base_theme}.</p> : null}
            <div className="d-flex flex-wrap gap-2">
              <button
                type="button"
                className="btn btn-sm btn-outline-primary"
                onClick={() =>
                  tryOn({
                    title: `${theme.name} theme with the ${layout?.name ?? ''} layout`,
                    src,
                    onUse: canManage && !inDraft ? use : undefined,
                    useLabel: 'Use this theme',
                  })
                }
              >
                Preview
              </button>
              {canManage && !inDraft ? (
                <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={() => void use()}>
                  Use this theme
                </button>
              ) : null}
              {canManage ? (
                <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => setEditing(theme)}>
                  {theme.source === 'store' ? 'Edit colors' : 'Customize'}
                </button>
              ) : null}
              {canManage && theme.source === 'store' ? (
                <>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-secondary"
                    onClick={() => {
                      const name = window.prompt('New name for this theme', theme.name)
                      if (name !== null && name.trim() !== '' && theme.uuid !== undefined) {
                        void run(async () => {
                          await updateStoreTheme(theme.uuid ?? '', { name: name.trim() })
                        }, 'Theme renamed.')
                      }
                    }}
                  >
                    Rename
                  </button>
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-danger"
                    disabled={busy}
                    onClick={() => {
                      if (window.confirm(`Delete the theme “${theme.name}”? Published versions keep their colors.`)) {
                        void run(async () => {
                          await deleteStoreTheme(theme.uuid ?? '')
                        }, 'Theme deleted.')
                      }
                    }}
                  >
                    Delete
                  </button>
                </>
              ) : null}
            </div>
          </div>
        </div>
      </div>
    )
  }

  return (
    <div>
      <p className="text-body-secondary">
        A theme is a color combination with matching fonts. Every theme here works with the{' '}
        <strong>{layout?.name}</strong> layout. Choose one, or customize it and save it as your own.
      </p>
      {draft.theme.customised && draft.theme.exists ? (
        <p className="small">
          The draft uses customised colors based on <strong>{draft.theme.name.replace(' (customised)', '')}</strong>.
        </p>
      ) : null}
      <h2 className="h6">Platform themes</h2>
      <div className="row g-3 mb-4">{platform.map(card)}</div>
      <h2 className="h6">My themes</h2>
      {own.length === 0 ? (
        <p className="small text-body-secondary">
          You haven't saved any themes yet. Use “Customize” on a theme above to make your own.
        </p>
      ) : (
        <div className="row g-3">{own.map(card)}</div>
      )}
      {hidden > 0 ? (
        <p className="small text-body-secondary mt-2">
          {hidden} of your themes are not offered by this layout and are hidden.
        </p>
      ) : null}
    </div>
  )
}
