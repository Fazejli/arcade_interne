import { Routes, Route, Navigate } from 'react-router-dom'
import { AuthProvider } from './AuthContext'
import { RouteProtegee } from './pages/Layout'
import Login from './pages/Login'
import ScriptsList from './pages/scripts/ScriptsList'
import ScriptEditor from './pages/scripts/ScriptEditor'
import Planning from './pages/Planning'
import Blocs from './pages/Blocs'
import Charte from './pages/Charte'
import Messages from './pages/Messages'
import Comptes from './pages/Comptes'
import Dashboard from './pages/Dashboard'
import Settings from './pages/Settings'

export default function App() {
  return (
    <AuthProvider>
      <Routes>
        <Route path="/connexion" element={<Login />} />
        <Route element={<RouteProtegee />}>
          <Route path="/" element={<Navigate to="/tableau-de-bord" replace />} />
          <Route path="/tableau-de-bord" element={<Dashboard />} />
          <Route path="/reglages" element={<Settings />} />
          <Route path="/scripts" element={<ScriptsList />} />
          <Route path="/scripts/:id" element={<ScriptEditor />} />
          <Route path="/planning" element={<Planning />} />
          <Route path="/blocs" element={<Blocs />} />
          <Route path="/charte" element={<Charte />} />
          <Route path="/messages" element={<Messages />} />
          <Route path="/comptes" element={<Comptes />} />
        </Route>
      </Routes>
    </AuthProvider>
  )
}
