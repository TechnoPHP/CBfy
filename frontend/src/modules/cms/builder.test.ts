import { describe, expect, it } from 'vitest'
import type { MenuItem, PageContent } from './api'
import * as b from './builder'
import * as t from './menuTree'
import { remaining } from '../../storefront/countdown'

function page(): PageContent {
  return {
    schema: 1,
    sections: [
      {
        id: 's1',
        settings: {},
        hidden_on: [],
        columns: [
          { id: 'c1', width: { phone: 12, tablet: 6, desktop: 6 }, widgets: [
            { id: 'w1', type: 'heading', settings: { text: 'A' }, hidden_on: [] },
            { id: 'w2', type: 'heading', settings: { text: 'B' }, hidden_on: [] },
          ] },
          { id: 'c2', width: { phone: 12, tablet: 6, desktop: 6 }, widgets: [] },
        ],
      },
      { id: 's2', settings: {}, hidden_on: [], columns: [{ id: 'c3', width: { phone: 12, tablet: 12, desktop: 12 }, widgets: [] }] },
    ],
  }
}

const ids = (content: PageContent, column: string) =>
  content.sections.flatMap((s) => s.columns).find((c) => c.id === column)?.widgets.map((w) => w.id)

describe('page builder state', () => {
  it('adds, moves, nudges across columns, duplicates and removes widgets', () => {
    let content = page()
    const added = b.addWidget(content, 'spacer', {}, { columnId: 'c2' })
    content = added.content
    expect(ids(content, 'c2')).toEqual([added.id])
    content = b.moveWidget(content, 'w2', 'c3', 0)
    expect(ids(content, 'c1')).toEqual(['w1'])
    expect(ids(content, 'c3')).toEqual(['w2'])
    // Nudging past the end of a column continues in the next one.
    content = b.nudgeWidget(content, 'w1', 1)
    expect(ids(content, 'c2')).toEqual(['w1', added.id])
    const copy = b.duplicateWidget(content, 'w1')
    expect(ids(copy.content, 'c2')).toEqual(['w1', copy.id, added.id])
    expect(b.findWidget(copy.content, copy.id)?.widget.settings).toEqual({ text: 'A' })
    expect(ids(b.removeWidget(copy.content, 'w1'), 'c2')).toEqual([copy.id, added.id])
    // Without a target a widget gets its own new section at the end.
    const alone = b.addWidget(page(), 'faq', {})
    expect(alone.content.sections).toHaveLength(3)
  })

  it('changes the column layout without losing widgets', () => {
    const one = b.setColumns(page(), 's1', '1')
    expect(one.sections[0]?.columns).toHaveLength(1)
    expect(one.sections[0]?.columns[0]?.widgets.map((w) => w.id)).toEqual(['w1', 'w2'])
    const four = b.setColumns(one, 's1', '4')
    expect(four.sections[0]?.columns).toHaveLength(4)
    expect(b.presetKey(four.sections[0]!)).toBe('4')
    expect(b.presetKey(page().sections[0]!)).toBe('2')
  })

  it('moves, duplicates and hides sections', () => {
    let content = b.moveSection(page(), 's2', 0)
    expect(content.sections.map((s) => s.id)).toEqual(['s2', 's1'])
    const copy = b.duplicateSection(content, 's1')
    expect(copy.content.sections).toHaveLength(3)
    const copied = copy.content.sections[2]!
    expect(copied.columns[0]?.widgets[0]?.id).not.toBe('w1')
    content = b.toggleHidden(copy.content, 's1', 'phone')
    expect(content.sections.find((s) => s.id === 's1')?.hidden_on).toEqual(['phone'])
    content = b.toggleHidden(content, 'w1', 'desktop')
    expect(b.findWidget(content, 'w1')?.widget.hidden_on).toEqual(['desktop'])
  })

  it('maps server errors to the section or widget they belong to', () => {
    const errors = b.errorsById(page(), {
      'content.sections.0.columns.0.widgets.1.settings.link': ['Use https.'],
      'content.sections.1.settings.background': ['Choose a theme color.'],
      title: ['Required'],
    })
    expect(errors).toEqual({ w2: { link: ['Use https.'] }, s2: { background: ['Choose a theme color.'] } })
  })

  it('undoes and redoes up to the limit', () => {
    let history = b.startHistory(page())
    history = b.record(history, b.removeSection(history.present, 's2'))
    history = b.record(history, b.removeSection(history.present, 's1'))
    expect(history.present.sections).toHaveLength(0)
    history = b.undo(history)
    expect(history.present.sections).toHaveLength(1)
    history = b.redo(history)
    expect(history.present.sections).toHaveLength(0)
    for (let i = 0; i < 60; i++) history = b.record(history, { ...history.present })
    expect(history.past).toHaveLength(b.HISTORY_LIMIT)
  })
})

const item = (label: string, children: MenuItem[] = []): MenuItem => ({ label, link: { kind: 'home' }, new_tab: false, children })

describe('menu tree editing', () => {
  const tree = [item('A', [item('A1', [item('A1a')]), item('A2')]), item('B')]

  it('flattens and rebuilds any depth', () => {
    const flat = t.flatten(tree)
    expect(flat.map((e) => [e.item.label, e.depth])).toEqual([['A', 0], ['A1', 1], ['A1a', 2], ['A2', 1], ['B', 0]])
    expect(t.build(flat)).toEqual(tree)
  })

  it('moves an item with its sub-items', () => {
    const flat = t.flatten(tree)
    const down = t.moveBlock(flat, 1, 1)
    expect(down.map((e) => e.item.label)).toEqual(['A', 'A2', 'A1', 'A1a', 'B'])
    const up = t.moveBlock(flat, 4, -1)
    expect(up.map((e) => e.item.label)).toEqual(['B', 'A', 'A1', 'A1a', 'A2'])
    expect(t.moveBlock(flat, 0, -1)).toBe(flat)
  })

  it('indents and outdents within the menu depth limit', () => {
    const flat = t.flatten(tree)
    expect(t.canIndent(flat, 4, null)).toBe(true)
    expect(t.build(t.indent(flat, 4, null))[0]?.children.map((c) => c.label)).toEqual(['A1', 'A2', 'B'])
    // Footer: two levels only.
    const footer = t.flatten([item('X', [item('Y')]), item('Z')])
    expect(t.canIndent(footer, 1, 2)).toBe(false)
    expect(t.canIndent(footer, 2, 2)).toBe(true)
    expect(t.outdent(flat, 2).find((e) => e.item.label === 'A1a')?.depth).toBe(1)
    // Nothing can go under the product categories item.
    const withSource = [t.newItem({ label: 'Cats', link: { kind: 'source', source: 'categories' }, new_tab: false }), ...t.flatten([item('Q')])]
    expect(t.canIndent(withSource, 1, null)).toBe(false)
  })

  it('drops a block at a valid depth', () => {
    const flat = t.flatten(tree)
    const dropped = t.dropBlock(flat, 4, 2, null)
    expect(dropped.map((e) => e.item.label)).toEqual(['A', 'A1', 'B', 'A1a', 'A2'])
    const footer = t.flatten([item('X', [item('Y')]), item('Z', [item('Z1')])])
    const capped = t.dropBlock(footer, 2, 1, 2)
    expect(Math.max(...capped.map((e) => e.depth))).toBeLessThan(2)
    expect(t.removeBlock(flat, 0).map((e) => e.item.label)).toEqual(['B'])
  })
})

describe('storefront countdown', () => {
  it('splits the remaining time', () => {
    expect(remaining(1_000_000 + 90_061_000, 1_000_000)).toEqual({ days: 1, hours: 1, minutes: 1, seconds: 1 })
    expect(remaining(1000, 2000)).toBeNull()
  })
})
