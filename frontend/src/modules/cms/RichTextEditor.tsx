import { EditorContent, useEditor, useEditorState } from '@tiptap/react'
import StarterKit from '@tiptap/starter-kit'
import { useEffect, useId } from 'react'

interface RichTextEditorProps {
  label: string
  value: string
  onChange: (html: string) => void
  readOnly?: boolean
  errors?: string[]
}

/**
 * Rich text for widgets (Phase 06, P6-D4): TipTap with exactly the formatting the server keeps
 * (HTMLPurifier allowlist in App\Cms\RichText): paragraphs, headings H2–H4, bold, italic,
 * underline, strike, links, lists, quotes, horizontal rules. Anything else pasted in is dropped
 * by the editor and again by the server.
 */
export function RichTextEditor({ label, value, onChange, readOnly = false, errors = [] }: RichTextEditorProps) {
  const id = useId()
  const editor = useEditor({
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3, 4] },
        code: false,
        codeBlock: false,
        link: {
          openOnClick: false,
          autolink: true,
          protocols: ['mailto', 'tel'],
          isAllowedUri: (url) => /^(https:\/\/|mailto:|tel:|\/(?!\/))/i.test(url),
        },
      }),
    ],
    content: value,
    editable: !readOnly,
    editorProps: {
      attributes: {
        class: 'form-control cms-richtext',
        'aria-labelledby': `${id}-label`,
        'aria-multiline': 'true',
        role: 'textbox',
      },
    },
    onUpdate: ({ editor: e }) => onChange(e.isEmpty ? '' : e.getHTML()),
  })

  // Another widget selected / version loaded: show its text (without echoing our own typing back).
  useEffect(() => {
    if (editor !== null && !editor.isDestroyed && editor.getHTML() !== value && !editor.isFocused) {
      editor.commands.setContent(value, { emitUpdate: false })
    }
  }, [editor, value])

  const state = useEditorState({
    editor,
    selector: ({ editor: e }) =>
      e === null
        ? null
        : {
            bold: e.isActive('bold'),
            italic: e.isActive('italic'),
            underline: e.isActive('underline'),
            strike: e.isActive('strike'),
            h2: e.isActive('heading', { level: 2 }),
            h3: e.isActive('heading', { level: 3 }),
            h4: e.isActive('heading', { level: 4 }),
            bullet: e.isActive('bulletList'),
            ordered: e.isActive('orderedList'),
            quote: e.isActive('blockquote'),
            link: e.isActive('link'),
          },
  })

  if (editor === null) return null

  const button = (key: string, text: string, active: boolean, run: () => void, title: string) => (
    <button
      key={key}
      type="button"
      className={`btn btn-sm ${active ? 'btn-secondary' : 'btn-outline-secondary'}`}
      aria-pressed={active}
      title={title}
      aria-label={title}
      disabled={readOnly}
      onMouseDown={(e) => e.preventDefault()}
      onClick={run}
    >
      {text}
    </button>
  )

  const setLink = () => {
    const previous = (editor.getAttributes('link').href as string | undefined) ?? ''
    const url = window.prompt('Link address (https://…, mailto:, tel: or /page on this store). Leave empty to remove.', previous)
    if (url === null) return
    if (url.trim() === '') {
      editor.chain().focus().extendMarkRange('link').unsetLink().run()
      return
    }
    editor.chain().focus().extendMarkRange('link').setLink({ href: url.trim() }).run()
  }

  return (
    <div className="mb-3">
      <div className="form-label" id={`${id}-label`}>
        {label}
      </div>
      <div className="btn-toolbar gap-1 mb-1" role="toolbar" aria-label={`${label}: formatting`}>
        <div className="btn-group">
          {button('b', 'B', state?.bold ?? false, () => editor.chain().focus().toggleBold().run(), 'Bold')}
          {button('i', 'I', state?.italic ?? false, () => editor.chain().focus().toggleItalic().run(), 'Italic')}
          {button('u', 'U', state?.underline ?? false, () => editor.chain().focus().toggleUnderline().run(), 'Underline')}
          {button('s', 'S', state?.strike ?? false, () => editor.chain().focus().toggleStrike().run(), 'Strikethrough')}
        </div>
        <div className="btn-group">
          {button('h2', 'H2', state?.h2 ?? false, () => editor.chain().focus().toggleHeading({ level: 2 }).run(), 'Heading 2')}
          {button('h3', 'H3', state?.h3 ?? false, () => editor.chain().focus().toggleHeading({ level: 3 }).run(), 'Heading 3')}
          {button('h4', 'H4', state?.h4 ?? false, () => editor.chain().focus().toggleHeading({ level: 4 }).run(), 'Heading 4')}
        </div>
        <div className="btn-group">
          {button('ul', '• List', state?.bullet ?? false, () => editor.chain().focus().toggleBulletList().run(), 'Bulleted list')}
          {button('ol', '1. List', state?.ordered ?? false, () => editor.chain().focus().toggleOrderedList().run(), 'Numbered list')}
          {button('q', '❝', state?.quote ?? false, () => editor.chain().focus().toggleBlockquote().run(), 'Quote')}
          {button('a', 'Link', state?.link ?? false, setLink, 'Link')}
        </div>
      </div>
      <EditorContent editor={editor} />
      {errors.length > 0 ? <div className="invalid-feedback d-block">{errors.join(' ')}</div> : null}
    </div>
  )
}
