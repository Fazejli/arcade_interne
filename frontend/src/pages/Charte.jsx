import { useEffect, useState } from 'react'
import { useCreateBlockNote } from '@blocknote/react'
import { BlockNoteView } from '@blocknote/mantine'
import '@blocknote/mantine/style.css'
import { appelApi } from '../api'
import { useAuth } from '../AuthContext'

export default function Charte() {
  const { aLaPermission } = useAuth()
  const peutEditer = aLaPermission('editer_charte')
  const [message, setMessage] = useState(null)
  const [pret, setPret] = useState(false)
  const editor = useCreateBlockNote()

  useEffect(() => {
    appelApi('/charte').then(async (d) => {
      const blocks = await editor.tryParseMarkdownToBlocks(d.charte.contenu_markdown || '')
      editor.replaceBlocks(editor.document, blocks)
      setPret(true)
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  async function enregistrer() {
    const contenuMarkdown = await editor.blocksToMarkdownLossy(editor.document)
    await appelApi('/charte', { method: 'PUT', body: { contenu_markdown: contenuMarkdown } })
    setMessage('Enregistré.')
    setTimeout(() => setMessage(null), 2000)
  }

  return (
    <div className="editeur-script">
      <div className="editeur-entete">
        <h1>Charte DA</h1>
        {peutEditer && <button onClick={enregistrer}>Enregistrer</button>}
      </div>
      {message && <p className="info">{message}</p>}
      {!pret ? (
        <p className="chargement">Chargement…</p>
      ) : (
        <div className="bloc-editeur">
          <BlockNoteView editor={editor} editable={peutEditer} />
        </div>
      )}
    </div>
  )
}
