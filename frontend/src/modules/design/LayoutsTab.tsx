import type { DesignContext } from './DesignPage'
import { previewUrl, type Layout, type ThemeRef } from './api'
import { PreviewFrame } from './PreviewFrame'

/**
 * Layout cards: a live thumbnail of the real storefront in that layout (store's own name, logo,
 * address, sample products) with the draft's colors where the layout offers them, plus the
 * layout's description and features.
 */
export function LayoutsTab({ library, draft, canManage, busy, change, tryOn }: DesignContext) {
  const live = library.live

  // The draft's colors where the layout offers that theme, otherwise its first theme.
  const themeFor = (layout: Layout): ThemeRef | 'draft' => {
    const base = draft.theme.base ?? draft.theme.ref
    if (draft.theme.exists && layout.theme_codes.includes(base)) return 'draft'
    return { source: 'platform', ref: layout.theme_codes[0] ?? 'daylight' }
  }

  const use = (layout: Layout) => {
    const changes: { layout_code: string; theme?: ThemeRef } = { layout_code: layout.code }
    const theme = themeFor(layout)
    if (theme !== 'draft') changes.theme = theme
    return change(changes, `${layout.name} layout chosen for the draft.`)
  }

  return (
    <div className="row g-4">
      {library.layouts.map((layout) => {
        const inDraft = draft.layout_code === layout.code
        const isLive = live.layout_code === layout.code
        const src = previewUrl(layout.code, themeFor(layout))
        return (
          <div className="col-lg-6" key={layout.code}>
            <div className={`card h-100 ${inDraft ? 'border-primary border-2' : ''}`}>
              <div className="p-2">
                <PreviewFrame src={src} title={`${layout.name} layout preview`} maxHeight={280} lazy />
              </div>
              <div className="card-body">
                <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                  <h2 className="h5 mb-0">{layout.name}</h2>
                  {isLive ? <span className="badge text-bg-success">Live</span> : null}
                  {inDraft ? <span className="badge text-bg-primary">In draft</span> : null}
                </div>
                <p className="small text-body-secondary">{layout.description}</p>
                <ul className="small mb-3">
                  {layout.features.map((f) => (
                    <li key={f}>{f}</li>
                  ))}
                </ul>
                <p className="small text-body-secondary mb-3">
                  {layout.themes === 'all' ? 'Works with every theme.' : `Works with ${layout.theme_codes.length} themes.`}
                </p>
                <div className="d-flex flex-wrap gap-2">
                  <button
                    type="button"
                    className="btn btn-sm btn-outline-primary"
                    onClick={() =>
                      tryOn({
                        title: `${layout.name} layout`,
                        src,
                        onUse: canManage && !inDraft ? () => use(layout) : undefined,
                        useLabel: 'Use this layout',
                      })
                    }
                  >
                    Preview on phone, tablet and desktop
                  </button>
                  {canManage && !inDraft ? (
                    <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={() => void use(layout)}>
                      Use this layout
                    </button>
                  ) : null}
                </div>
              </div>
            </div>
          </div>
        )
      })}
    </div>
  )
}
