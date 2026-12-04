import type { Tokens } from './api'

const SERIF = ['old_style', 'transitional', 'slab']

function family(code: unknown): string {
  if (typeof code !== 'string') return 'system-ui, sans-serif'
  if (code === 'monospace') return 'ui-monospace, monospace'
  return SERIF.includes(code) ? 'Georgia, Cambria, serif' : 'system-ui, -apple-system, "Segoe UI", sans-serif'
}

function color(tokens: Tokens, name: string, fallback = '#888888'): string {
  const value = tokens[name]
  return typeof value === 'string' ? value : fallback
}

/**
 * A small store mock-up drawn from a theme's colors and fonts: announcement bar, header, hero
 * with a button, a product card, text, a link and the footer. Lets admins compare themes at a
 * glance, before opening the full preview.
 */
export function ThemeMockup({ tokens, name }: { tokens: Tokens; name: string }) {
  const c = (n: string) => color(tokens, n)
  return (
    <div
      role="img"
      aria-label={`${name} theme sample`}
      className="overflow-hidden rounded border"
      style={{ background: c('background'), color: c('text'), fontFamily: family(tokens.body_font), fontSize: 11 }}
    >
      <div style={{ background: c('announcement_bg'), color: c('announcement_text'), textAlign: 'center', padding: '2px 0', fontSize: 9 }}>
        Free delivery this week
      </div>
      <div
        className="d-flex justify-content-between align-items-center"
        style={{ background: c('header_bg'), color: c('header_text'), padding: '6px 10px', borderBottom: `1px solid ${c('border')}` }}
      >
        <strong style={{ fontFamily: family(tokens.heading_font) }}>Your store</strong>
        <span style={{ fontSize: 9 }}>Home · Shop · About</span>
      </div>
      <div style={{ background: c('secondary'), color: c('on_secondary'), padding: '10px' }}>
        <div style={{ fontFamily: family(tokens.heading_font), fontWeight: Number(tokens.heading_weight ?? 700), fontSize: 14 }}>
          New season
        </div>
        <span
          className="d-inline-block mt-1"
          style={{ background: c('primary'), color: c('on_primary'), padding: '2px 8px', borderRadius: 4, fontSize: 9 }}
        >
          Shop now
        </span>
      </div>
      <div className="d-flex gap-2" style={{ padding: 10 }}>
        <div style={{ background: c('surface'), border: `1px solid ${c('border')}`, borderRadius: 4, padding: 6, width: '45%' }}>
          <div style={{ height: 28, background: c('primary'), opacity: 0.2, borderRadius: 2 }} />
          <div style={{ marginTop: 4 }}>Linen tote</div>
          <span style={{ background: c('accent'), color: c('background'), fontSize: 8, padding: '0 4px', borderRadius: 2 }}>Sale</span>
        </div>
        <div style={{ flex: 1 }}>
          <div>Body text</div>
          <div style={{ color: c('muted_text') }}>Secondary text</div>
          <div style={{ color: c('link'), textDecoration: 'underline' }}>A link</div>
        </div>
      </div>
      <div style={{ background: c('footer_bg'), color: c('footer_text'), padding: '4px 10px', fontSize: 9 }}>Footer</div>
    </div>
  )
}
