import { lazy, Suspense } from 'react'
import { LoadingState } from '../../shared/ui/StateViews'

// Phase 06: the page builder (TipTap, dnd-kit) is a separate chunk, loaded only on its own screen.
const PageEditor = lazy(async () => ({ default: (await import('./PageEditor')).PageEditor }))

export function LazyPageEditor() {
  return (
    <Suspense fallback={<LoadingState label="Loading the page builder…" />}>
      <PageEditor />
    </Suspense>
  )
}
