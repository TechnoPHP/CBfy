import type { MenuItem } from './api'

/**
 * Menu trees edited as a flat list with depths (Phase 06, CR-03): moving an item moves its
 * sub-items with it; indent / outdent change the depth. The tree has no depth limit except the
 * one the menu sets (footer: 2 levels). Pure functions, so they are easy to test.
 */

export interface FlatItem {
  key: string
  depth: number
  item: Omit<MenuItem, 'children'>
}

let seq = 0
const nextKey = () => `m${++seq}`

export function flatten(items: MenuItem[], depth = 0, out: FlatItem[] = []): FlatItem[] {
  for (const { children, ...item } of items) {
    out.push({ key: nextKey(), depth, item })
    flatten(children, depth + 1, out)
  }
  return out
}

export function build(flat: FlatItem[]): MenuItem[] {
  const root: MenuItem[] = []
  const stack: MenuItem[][] = [root]
  for (const entry of flat) {
    const node: MenuItem = { ...entry.item, children: [] }
    const depth = Math.min(entry.depth, stack.length - 1)
    stack.length = depth + 1
    stack[depth]!.push(node)
    stack.push(node.children)
  }
  return root
}

/** End index (exclusive) of the block an item and its sub-items occupy. */
export function blockEnd(flat: FlatItem[], index: number): number {
  const depth = flat[index]?.depth ?? 0
  let end = index + 1
  while (end < flat.length && (flat[end]?.depth ?? 0) > depth) end++
  return end
}

const isSource = (entry: FlatItem | undefined) => entry?.item.link.kind === 'source'

/** Whether the item can become a sub-item of the one above it. */
export function canIndent(flat: FlatItem[], index: number, maxDepth: number | null): boolean {
  const entry = flat[index]
  const previous = flat[index - 1]
  if (entry === undefined || previous === undefined || isSource(entry)) return false
  const above = flat.slice(0, index).reverse().find((e) => e.depth <= entry.depth)
  if (above === undefined) return false
  // The new parent is the nearest item above at the same depth.
  const parent = above.depth === entry.depth ? above : undefined
  if (parent === undefined || isSource(parent)) return false
  const deepest = Math.max(...flat.slice(index, blockEnd(flat, index)).map((e) => e.depth))
  return maxDepth === null || deepest + 1 < maxDepth
}

export function indent(flat: FlatItem[], index: number, maxDepth: number | null): FlatItem[] {
  if (!canIndent(flat, index, maxDepth)) return flat
  const end = blockEnd(flat, index)
  return flat.map((e, i) => (i >= index && i < end ? { ...e, depth: e.depth + 1 } : e))
}

export function outdent(flat: FlatItem[], index: number): FlatItem[] {
  const entry = flat[index]
  if (entry === undefined || entry.depth === 0) return flat
  const end = blockEnd(flat, index)
  return flat.map((e, i) => (i >= index && i < end ? { ...e, depth: e.depth - 1 } : e))
}

/** Move an item (with its sub-items) before or after its neighbouring item at the same level. */
export function moveBlock(flat: FlatItem[], index: number, direction: -1 | 1): FlatItem[] {
  const entry = flat[index]
  if (entry === undefined) return flat
  const end = blockEnd(flat, index)
  const block = flat.slice(index, end)
  const rest = [...flat.slice(0, index), ...flat.slice(end)]
  if (direction === -1) {
    // Previous sibling: nearest item above at the same depth, before any shallower one.
    let target = index - 1
    while (target >= 0 && (flat[target]?.depth ?? 0) > entry.depth) target--
    if (target < 0 || (flat[target]?.depth ?? 0) < entry.depth) return flat
    return [...rest.slice(0, target), ...block, ...rest.slice(target)]
  }
  const next = flat[end]
  if (next === undefined || next.depth !== entry.depth) return flat
  const nextEnd = blockEnd(flat, end)
  const insertAt = nextEnd - block.length
  return [...rest.slice(0, insertAt), ...block, ...rest.slice(insertAt)]
}

/** Drag and drop: move a block to where another item is, keeping a valid depth there. */
export function dropBlock(flat: FlatItem[], from: number, to: number, maxDepth: number | null): FlatItem[] {
  if (from === to) return flat
  const end = blockEnd(flat, from)
  if (to >= from && to < end) return flat
  const block = flat.slice(from, end)
  const rest = [...flat.slice(0, from), ...flat.slice(end)]
  const targetKey = flat[to]?.key
  let insertAt = rest.findIndex((e) => e.key === targetKey)
  if (insertAt < 0) insertAt = rest.length
  else if (to > from) insertAt += blockEnd(rest, insertAt) - insertAt
  const above = rest[insertAt - 1]
  const allowed = above === undefined ? 0 : isSource(above) ? above.depth : above.depth + 1
  const base = block[0]?.depth ?? 0
  let shift = Math.min(base, allowed) - base
  const deepest = Math.max(...block.map((e) => e.depth)) + shift
  if (maxDepth !== null && deepest >= maxDepth) shift -= deepest - (maxDepth - 1)
  const moved = block.map((e) => ({ ...e, depth: Math.max(0, e.depth + shift) }))
  return [...rest.slice(0, insertAt), ...moved, ...rest.slice(insertAt)]
}

export function removeBlock(flat: FlatItem[], index: number): FlatItem[] {
  return [...flat.slice(0, index), ...flat.slice(blockEnd(flat, index))]
}

export function newItem(item: Omit<MenuItem, 'children'>, depth = 0): FlatItem {
  return { key: nextKey(), depth, item }
}
