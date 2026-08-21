import { useEffect, useState } from 'react'
import { appelApi } from '../api'

export default function Messages() {
  const [messages, setMessages] = useState([])
  const [annuaire, setAnnuaire] = useState([])
  const [form, setForm] = useState({ destinataire_id: '', sujet: '', contenu: '' })
  const [erreur, setErreur] = useState(null)
  const [info, setInfo] = useState(null)

  useEffect(() => {
    charger()
    appelApi('/comptes/annuaire').then((d) => setAnnuaire(d.comptes))
  }, [])

  function charger() {
    appelApi('/messages').then((d) => setMessages(d.messages)).catch((e) => setErreur(e.message))
  }

  async function envoyer(e) {
    e.preventDefault()
    setErreur(null)
    setInfo(null)
    try {
      const d = await appelApi('/messages', {
        method: 'POST',
        body: { ...form, destinataire_id: Number(form.destinataire_id) },
      })
      if (d.email_envoye) {
        setInfo('Message envoyé.')
      } else {
        setErreur(`Message enregistré, mais l'envoi par email a échoué : ${d.erreur_envoi || 'raison inconnue'}`)
      }
      setForm({ destinataire_id: '', sujet: '', contenu: '' })
      charger()
    } catch (err) {
      setErreur(err.message)
    }
  }

  return (
    <div>
      <h1>Messages</h1>
      {erreur && <p className="erreur">{erreur}</p>}
      {info && <p className="info">{info}</p>}

      <form onSubmit={envoyer} className="formulaire-message">
        <select
          value={form.destinataire_id}
          onChange={(e) => setForm({ ...form, destinataire_id: e.target.value })}
          required
        >
          <option value="">Destinataire…</option>
          {annuaire.map((c) => (
            <option key={c.id} value={c.id}>
              {c.nom_affiche} ({c.email})
            </option>
          ))}
        </select>
        <input
          placeholder="Sujet"
          value={form.sujet}
          onChange={(e) => setForm({ ...form, sujet: e.target.value })}
          required
        />
        <textarea
          placeholder="Message…"
          value={form.contenu}
          onChange={(e) => setForm({ ...form, contenu: e.target.value })}
          required
        />
        <button type="submit">Envoyer</button>
      </form>

      <div className="table-scroll">
      <table className="table-liste">
        <thead>
          <tr>
            <th>De</th>
            <th>À</th>
            <th>Sujet</th>
            <th>Envoyé</th>
            <th>Date</th>
          </tr>
        </thead>
        <tbody>
          {messages.map((m) => (
            <tr key={m.id}>
              <td>{m.expediteur_nom}</td>
              <td>{m.destinataire_nom}</td>
              <td>{m.sujet}</td>
              <td>{m.email_envoye ? '✓' : '✗'}</td>
              <td>{m.cree_le}</td>
            </tr>
          ))}
          {messages.length === 0 && (
            <tr>
              <td colSpan={5}>Aucun message.</td>
            </tr>
          )}
        </tbody>
      </table>
      </div>
    </div>
  )
}
