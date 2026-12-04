import { useCallback, useEffect, useId, useState, type DragEvent } from 'react'
import { Link } from 'react-router'
import { ApiError } from '../../shared/api/client'
import { Modal } from '../../shared/ui/Modal'
import { EmptyState, ErrorState, LoadingState } from '../../shared/ui/StateViews'
import { deleteMedia, listMedia, updateMedia, uploadMedia, type MediaItem, type MediaUse } from './api'
import { describeUse } from './format'

/**
 * The store's image library (Phase 06, P6-D3): one grid used by the Media screen and by the
 * picker in the page builder. Images go to the store's own S3 (Phase 05 Addendum A).
 */


interface MediaGridProps {
  /** Picker mode: clicking an image selects it. */
  selectable?: boolean
  selected?: number[]
  onToggle?: (item: MediaItem) => void
  canManage: boolean
  /** Manage mode: open the details of an image. */
  onOpen?: (item: MediaItem) => void
  reloadKey?: number
}

export function MediaGrid({ selectable = false, selected = [], onToggle, canManage, onOpen, reloadKey = 0 }: MediaGridProps) {
  const [items, setItems] = useState<MediaItem[] | null>(null)
  const [ready, setReady] = useState(true)
  const [search, setSearch] = useState('')
  const [query, setQuery] = useState('')
  const [error, setError] = useState<ApiError | null>(null)
  const [uploading, setUploading] = useState(0)
  const [uploadError, setUploadError] = useState<string | null>(null)
  const [refresh, setRefresh] = useState(0)
  const inputId = useId()

  useEffect(() => {
    let active = true
    listMedia({ search: query, kind: selectable ? 'image' : '' })
      .then((result) => {
        if (!active) return
        setItems(result.items)
        setReady(result.storageReady)
        setError(null)
      })
      .catch((e: unknown) => {
        if (active) setError(e instanceof ApiError ? e : new ApiError(0, 'UNKNOWN', 'The images could not be loaded.'))
      })
    return () => {
      active = false
    }
  }, [query, selectable, refresh, reloadKey])

  const upload = useCallback(async (files: FileList | File[]) => {
    setUploadError(null)
    const list = Array.from(files)
    setUploading(list.length)
    for (const file of list) {
      try {
        const item = await uploadMedia(file)
        if (selectable) onToggle?.(item)
      } catch (e) {
        setUploadError(`${file.name}: ${e instanceof ApiError ? e.message : 'upload failed.'}`)
      }
      setUploading((n) => n - 1)
    }
    setRefresh((n) => n + 1)
  }, [onToggle, selectable])

  const onDrop = (event: DragEvent) => {
    event.preventDefault()
    if (canManage && event.dataTransfer.files.length > 0) void upload(event.dataTransfer.files)
  }

  if (error !== null) return <ErrorState message={error.message} requestId={error.requestId} onRetry={() => setRefresh((n) => n + 1)} />

  return (
    <div onDragOver={(e) => e.preventDefault()} onDrop={onDrop}>
      <div className="d-flex flex-wrap gap-2 align-items-end mb-3">
        <form
          className="d-flex gap-2"
          role="search"
          onSubmit={(e) => {
            e.preventDefault()
            setQuery(search)
          }}
        >
          <label className="visually-hidden" htmlFor={`${inputId}-search`}>
            Search images
          </label>
          <input
            id={`${inputId}-search`}
            className="form-control form-control-sm"
            type="search"
            placeholder="Search by name or alt text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
          />
          <button className="btn btn-sm btn-outline-secondary" type="submit">
            Search
          </button>
        </form>
        {canManage && ready ? (
          <div className="ms-auto">
            <label className="btn btn-sm btn-primary mb-0" htmlFor={`${inputId}-upload`}>
              {uploading > 0 ? `Uploading ${uploading}…` : 'Upload images'}
            </label>
            <input
              id={`${inputId}-upload`}
              className="visually-hidden"
              type="file"
              accept="image/jpeg,image/png,image/webp,image/gif"
              multiple
              onChange={(e) => {
                if (e.target.files) void upload(e.target.files)
                e.target.value = ''
              }}
            />
          </div>
        ) : null}
      </div>
      {!ready ? (
        <div className="alert alert-warning">
          Set up media storage first: <Link to="/settings/integrations/storage">Settings → Integrations → Media storage</Link>.
        </div>
      ) : null}
      {uploadError !== null ? (
        <div className="alert alert-danger" role="alert">
          {uploadError}
        </div>
      ) : null}
      {items === null ? (
        <LoadingState label="Loading images…" />
      ) : items.length === 0 ? (
        <EmptyState title={query === '' ? 'No images yet.' : 'No images match.'}>
          {canManage && ready ? <p className="small">Upload images or drop them here.</p> : null}
        </EmptyState>
      ) : (
        <ul className="row row-cols-2 row-cols-sm-3 row-cols-lg-6 g-2 list-unstyled mb-0">
          {items.map((item) => {
            const isSelected = selected.includes(item.id)
            return (
              <li key={item.id} className="col">
                <button
                  type="button"
                  className={`btn p-0 w-100 border ${isSelected ? 'border-primary border-3' : ''}`}
                  aria-pressed={selectable ? isSelected : undefined}
                  onClick={() => (selectable ? onToggle?.(item) : onOpen?.(item))}
                >
                  {item.url ? (
                    <img src={item.url} alt={item.alt_text} className="w-100 object-fit-cover" style={{ aspectRatio: '1' }} loading="lazy" />
                  ) : (
                    <span className="d-block bg-body-tertiary" style={{ aspectRatio: '1' }} />
                  )}
                  <span className="d-block small text-truncate px-1">{item.title !== '' ? item.title : item.original_name}</span>
                  {item.kind !== 'image' ? <span className="badge text-bg-secondary mb-1">{item.kind}</span> : null}
                  {item.alt_text === '' ? <span className="badge text-bg-warning mb-1">No alt text</span> : null}
                </button>
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}

interface MediaPickerProps {
  multiple?: boolean
  initial?: number[]
  canManage: boolean
  onClose: () => void
  onChoose: (items: MediaItem[]) => void
}

/** Picker dialog for image fields in the builder. */
export function MediaPicker({ multiple = false, initial = [], canManage, onClose, onChoose }: MediaPickerProps) {
  const [chosen, setChosen] = useState<MediaItem[]>([])
  const ids = chosen.map((c) => c.id)
  const toggle = useCallback(
    (item: MediaItem) => {
      setChosen((current) => {
        if (!multiple) return [item]
        return current.some((c) => c.id === item.id) ? current.filter((c) => c.id !== item.id) : [...current, item]
      })
    },
    [multiple],
  )
  return (
    <Modal
      title={multiple ? 'Choose images' : 'Choose an image'}
      size="xl"
      onClose={onClose}
      footer={
        <>
          <span className="me-auto small text-body-secondary">
            {multiple ? `${chosen.length} chosen${initial.length > 0 ? ' (added to the current ones)' : ''}` : null}
          </span>
          <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn btn-primary" disabled={chosen.length === 0} onClick={() => onChoose(chosen)}>
            {multiple ? 'Add' : 'Use this image'}
          </button>
        </>
      }
    >
      <MediaGrid selectable selected={ids} onToggle={toggle} canManage={canManage} />
    </Modal>
  )
}

interface MediaDetailsProps {
  item: MediaItem
  canManage: boolean
  onClose: () => void
  onChanged: () => void
}

/** Details of one image: alt text, title, where it is used, delete (with the P6-D11 rules). */
export function MediaDetails({ item, canManage, onClose, onChanged }: MediaDetailsProps) {
  const [alt, setAlt] = useState(item.alt_text)
  const [title, setTitle] = useState(item.title)
  const [busy, setBusy] = useState(false)
  const [message, setMessage] = useState<string | null>(null)
  const [uses, setUses] = useState<MediaUse[]>(item.used_in ?? [])
  const [confirmOld, setConfirmOld] = useState(false)
  const altId = useId()

  const save = async () => {
    setBusy(true)
    setMessage(null)
    try {
      await updateMedia(item.id, { alt_text: alt, title })
      onChanged()
      onClose()
    } catch (e) {
      setMessage(e instanceof ApiError ? e.message : 'The image could not be saved.')
    } finally {
      setBusy(false)
    }
  }

  const remove = async () => {
    setBusy(true)
    setMessage(null)
    try {
      await deleteMedia(item.id, confirmOld)
      onChanged()
      onClose()
    } catch (e) {
      if (e instanceof ApiError && e.status === 409) {
        const usedIn = Array.isArray(e.details.used_in) ? (e.details.used_in as MediaUse[]) : []
        setUses(usedIn)
        setConfirmOld(e.details.reason === 'old_versions')
      }
      setMessage(e instanceof ApiError ? e.message : 'The image could not be deleted.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal
      title={item.title !== '' ? item.title : item.original_name}
      size="lg"
      onClose={onClose}
      footer={
        canManage ? (
          <>
            <button type="button" className="btn btn-outline-danger me-auto" disabled={busy} onClick={() => void remove()}>
              {confirmOld ? 'Delete anyway' : 'Delete'}
            </button>
            <button type="button" className="btn btn-outline-secondary" onClick={onClose}>
              Cancel
            </button>
            <button type="button" className="btn btn-primary" disabled={busy} onClick={() => void save()}>
              Save
            </button>
          </>
        ) : undefined
      }
    >
      <div className="row g-3">
        <div className="col-md-5">
          {item.url ? <img src={item.url} alt={item.alt_text} className="img-fluid rounded border" /> : null}
          <p className="small text-body-secondary mt-2 mb-0">
            {item.width} × {item.height} px · {Math.round(item.bytes / 1024)} KB · {item.original_name}
          </p>
        </div>
        <div className="col-md-7">
          {message !== null ? (
            <div className="alert alert-warning" role="alert">
              {message}
            </div>
          ) : null}
          <div className="mb-3">
            <label className="form-label" htmlFor={altId}>
              Alt text
            </label>
            <textarea
              id={altId}
              className="form-control"
              rows={2}
              maxLength={255}
              value={alt}
              readOnly={!canManage}
              onChange={(e) => setAlt(e.target.value)}
              aria-describedby={`${altId}-hint`}
            />
            <div id={`${altId}-hint`} className="form-text">
              Describes the picture for people who can't see it and for search engines.
            </div>
          </div>
          <div className="mb-3">
            <label className="form-label" htmlFor={`${altId}-title`}>
              Title (only in the admin)
            </label>
            <input
              id={`${altId}-title`}
              className="form-control"
              maxLength={120}
              value={title}
              readOnly={!canManage}
              onChange={(e) => setTitle(e.target.value)}
            />
          </div>
          <h3 className="h6">Used in</h3>
          {uses.length === 0 ? (
            <p className="small text-body-secondary">Not used anywhere.</p>
          ) : (
            <ul className="small">
              {uses.map((use, i) => (
                <li key={i}>{describeUse(use)}</li>
              ))}
            </ul>
          )}
        </div>
      </div>
    </Modal>
  )
}
