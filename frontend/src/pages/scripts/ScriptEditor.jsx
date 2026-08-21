import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useCreateBlockNote } from '@blocknote/react'
import { BlockNoteView } from '@blocknote/mantine'
import '@blocknote/mantine/style.css'
import { appelApi } from '../../api'
import { useAuth } from '../../AuthContext'

const STATUTS = [
  ['brouillon', 'Brouillon'],
  ['en_relecture', 'En relecture'],
  ['valide', 'Validé'],
  ['envoye_monteur', 'Envoyé au monteur'],
  ['monte', 'Monté'],
]

export default function ScriptEditor() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { utilisateur, aLaPermission } = useAuth()
  const editor = useCreateBlockNote()

  const [script, setScript] = useState(null)
  const [titre, setTitre] = useState('')
  const [commentaires, setCommentaires] = useState([])
  const [nouveauCommentaire, setNouveauCommentaire] = useState('')
  const [message, setMessage] = useState(null)
  const [erreur, setErreur] = useState(null)

  const peutEcrire = aLaPermission('ecrire_scripts')

  useEffect(() => {
    appelApi(`/scripts/${id}`).then(async (d) => {
      setScript(d.script)
      setTitre(d.script.titre)
      const blocks = await editor.tryParseMarkdownToBlocks(d.script.contenu_markdown || '')
      editor.replaceBlocks(editor.document, blocks)
    })
    appelApi(`/scripts/${id}/commentaires`).then((d) => setCommentaires(d.commentaires))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  async function enregistrer() {
    setErreur(null)
    try {
      const contenuMarkdown = await editor.blocksToMarkdownLossy(editor.document)
      await appelApi(`/scripts/${id}`, { method: 'PATCH', body: { titre, contenu_markdown: contenuMarkdown } })
      setMessage('Enregistré.')
      setTimeout(() => setMessage(null), 2000)
    } catch (e) {
      setErreur(e.message)
    }
  }

  async function changerStatut(statut) {
    await appelApi(`/scripts/${id}/statut`, { method: 'PATCH', body: { statut } })
    setScript({ ...script, statut })
  }

  async function reconnaitreBlocs() {
    setErreur(null)
    try {
      const d = await appelApi(`/scripts/${id}/reconnaitre-blocs`, { method: 'POST' })
      const blocks = await editor.tryParseMarkdownToBlocks(d.contenu_markdown || '')
      editor.replaceBlocks(editor.document, blocks)
      setMessage(`${d.images_inserees} image(s) insérée(s) sur ${d.blocs_reconnus} bloc(s) reconnu(s).`)
    } catch (e) {
      setErreur(e.message)
    }
  }

  async function archiver() {
    if (!confirm('Archiver ce script ? Il ne sera plus listé par défaut.')) return
    await appelApi(`/scripts/${id}/archiver`, { method: 'POST' })
    navigate('/scripts')
  }

  async function supprimer() {
    if (!confirm('Supprimer définitivement ce script ? Cette action est irréversible.')) return
    await appelApi(`/scripts/${id}`, { method: 'DELETE' })
    navigate('/scripts')
  }

  async function envoyerCommentaire(e) {
    e.preventDefault()
    if (!nouveauCommentaire.trim()) return
    await appelApi(`/scripts/${id}/commentaires`, { method: 'POST', body: { contenu: nouveauCommentaire } })
    setNouveauCommentaire('')
    appelApi(`/scripts/${id}/commentaires`).then((d) => setCommentaires(d.commentaires))
  }

  if (!script) return <p className="chargement">Chargement…</p>

  return (
    <div className="editeur-script">
      <div className="editeur-entete">
        <input
          className="editeur-titre"
          value={titre}
          onChange={(e) => setTitre(e.target.value)}
          disabled={!peutEcrire}
        />
        <select value={script.statut} onChange={(e) => changerStatut(e.target.value)} disabled={!peutEcrire}>
          {STATUTS.map(([v, l]) => (
            <option key={v} value={v}>
              {l}
            </option>
          ))}
        </select>
        {peutEcrire && <button onClick={reconnaitreBlocs}>Reconnaître les blocs</button>}
        {peutEcrire && <button onClick={enregistrer}>Enregistrer</button>}
        {peutEcrire && <button onClick={archiver}>Archiver</button>}
        {utilisateur.est_root && (
          <button onClick={supprimer} className="bouton-danger">
            Supprimer
          </button>
        )}
      </div>

      {message && <p className="info">{message}</p>}
      {erreur && <p className="erreur">{erreur}</p>}

      <div className="bloc-editeur">
        <BlockNoteView editor={editor} editable={peutEcrire} />
      </div>

      <section className="commentaires">
        <h2>Commentaires</h2>
        {commentaires.map((c) => (
          <div key={c.id} className="commentaire">
            <strong>{c.auteur_nom}</strong> — <span className="date">{c.cree_le}</span>
            <p>{c.contenu}</p>
          </div>
        ))}
        {aLaPermission('commenter') && (
          <form onSubmit={envoyerCommentaire}>
            <textarea
              value={nouveauCommentaire}
              onChange={(e) => setNouveauCommentaire(e.target.value)}
              placeholder="Ajouter un commentaire…"
            />
            <button type="submit">Commenter</button>
          </form>
        )}
      </section>
    </div>
  )
}
