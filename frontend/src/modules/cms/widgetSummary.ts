import type { Settings, WidgetDefinition } from './api'

/** A one-line, readable summary of a widget for the builder canvas ("mini-render"). */
export function widgetSummary(definition: WidgetDefinition | undefined, settings: Settings): string {
  if (definition === undefined) return 'This widget is no longer available.'
  const text = (key: string): string => {
    const value = settings[key]
    return typeof value === 'string' ? value : ''
  }
  const plain = (html: string): string => html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
  const count = (key: string): number => (Array.isArray(settings[key]) ? (settings[key] as unknown[]).length : 0)
  const cut = (value: string): string => (value.length > 90 ? `${value.slice(0, 88)}…` : value)

  switch (definition.type) {
    case 'heading':
      return cut(text('text'))
    case 'rich_text':
      return cut(plain(text('content'))) || 'Empty text'
    case 'image':
      return settings.image === null || settings.image === undefined ? 'No image chosen' : cut(text('caption') || 'Image')
    case 'gallery':
      return `${count('images')} pictures`
    case 'video':
      return text('url') === '' ? 'No video link yet' : cut(text('title'))
    case 'image_text':
    case 'call_to_action':
      return cut(text('heading'))
    case 'button':
      return cut(text('label'))
    case 'hero': {
      const slides = Array.isArray(settings.slides) ? (settings.slides as Settings[]) : []
      const first = slides[0]
      const heading = first && typeof first.heading === 'string' ? first.heading : ''
      return `${cut(heading)}${slides.length > 1 ? ` (+${slides.length - 1} slides)` : ''}`
    }
    case 'promo_banner':
      return cut(text('text'))
    case 'countdown':
      return text('ends_at') === '' ? 'No end date yet' : `Ends ${text('ends_at').replace('T', ' ')}`
    case 'testimonials':
    case 'logos':
    case 'faq':
      return `${cut(text('heading'))} · ${count('items')} entries`
    case 'spacer':
      return `Height: ${text('height').toUpperCase()}`
    case 'divider':
      return `${text('style')} line`
    default:
      return cut(text('heading') || definition.description)
  }
}
