import type { ReactNode } from 'react'

/** Centered card for the sign-in screens (no admin navigation). */
export function AuthLayout({ title, children }: { title: string; children: ReactNode }) {
  return (
    <main id="main" className="container py-5">
      <div className="row justify-content-center">
        <div className="col-12 col-sm-10 col-md-7 col-lg-5">
          <div className="card shadow-sm">
            <div className="card-body p-4">
              <h1 className="h4 mb-4">{title}</h1>
              {children}
            </div>
          </div>
        </div>
      </div>
    </main>
  )
}
