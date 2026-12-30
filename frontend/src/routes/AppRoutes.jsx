import { lazy, Suspense, useEffect, useState } from "react";
import { BrowserRouter, Navigate, Route, Routes, useLocation } from "react-router-dom";
import api from "../services/api";
import Login from "../pages/Login";
import Dashboard from "../pages/Dashboard";
import Users from "../pages/Users";
import Appointments from "../pages/Appointments";
import Assistant from "../pages/Assistant";
import CheckIn from "../pages/CheckIn";
import MedicalVisit from "../pages/MedicalVisit";
import MedicalRecords from "../pages/MedicalRecords";
import MedicalRecord from "../pages/MedicalRecord";
import Approvals from "../pages/Approvals";
import QueueDisplay from "../pages/QueueDisplay";
import ClinicSettings from "../pages/ClinicSettings";

const Patients = lazy(() => import("../pages/Patients"));

const rolePaths = { admin: "/admin", medico: "/medico", recepcao: "/recepcao", financeiro: "/financeiro" };

function ProtectedRoute({ role, users = false, patients = false, appointments = false, assistant = false, checkIn = false, medicalVisit = false, records = false, record = false, approvals = false, queueDisplay = false, clinicSettings = false }) {
  const [state, setState] = useState({ loading: true, user: null, unavailable: false });
  const location = useLocation();
  useEffect(() => {
    let active = true;
    if (!localStorage.getItem("medicore_token")) return;
    api.get("/me").then(({ data }) => {
      if (active) setState({ loading: false, user: data.user, unavailable: false });
    }).catch((error) => {
      if (!active) return;
      if (error.response?.status === 401) {
        localStorage.removeItem("medicore_token");
        setState({ loading: false, user: null, unavailable: false });
      } else setState({ loading: false, user: null, unavailable: true });
    });
    return () => { active = false; };
  }, [location.pathname]);
  if (!localStorage.getItem("medicore_token")) return <Navigate to="/" replace />;
  if (state.loading) return <main className="status">Verificando acesso...</main>;
  if (state.unavailable) return <main className="status">Não foi possível conectar ao servidor. Tente novamente mais tarde.</main>;
  if (!state.user || !rolePaths[state.user.role]) return <Navigate to="/" replace />;
  if (!(Array.isArray(role) ? role.includes(state.user.role) : state.user.role === role)) return <Navigate to={rolePaths[state.user.role]} replace />;
  return users ? <Users currentUser={state.user} /> : patients ? <Suspense fallback={<main className="status">Carregando pacientes...</main>}><Patients currentUser={state.user} /></Suspense> : appointments ? <Appointments currentUser={state.user} /> : assistant ? <Assistant user={state.user} /> : checkIn ? <CheckIn user={state.user} /> : medicalVisit ? <MedicalVisit user={state.user} /> : records ? <MedicalRecords user={state.user} /> : record ? <MedicalRecord user={state.user} /> : approvals ? <Approvals user={state.user} /> : queueDisplay ? <QueueDisplay /> : clinicSettings ? <ClinicSettings user={state.user} /> : <Dashboard user={state.user} />;
}

export default function AppRoutes() {
  return <BrowserRouter><Routes>
    <Route path="/" element={<Login />} />
    <Route path="/admin/usuarios" element={<ProtectedRoute role="admin" users />} />
    <Route path="/admin/clinica" element={<ProtectedRoute role="admin" clinicSettings />} />
    <Route path="/pacientes" element={<ProtectedRoute role={["admin", "medico", "recepcao"]} patients />} />
    <Route path="/agenda" element={<ProtectedRoute role={["admin", "medico", "recepcao"]} appointments />} />
    <Route path="/assistente" element={<ProtectedRoute role={["admin", "medico", "recepcao", "financeiro"]} assistant />} />
    <Route path="/aprovacoes" element={<ProtectedRoute role={["admin", "medico", "recepcao", "financeiro"]} approvals />} />
    <Route path="/check-in" element={<ProtectedRoute role={["admin", "recepcao"]} checkIn />} />
    <Route path="/painel-senhas" element={<ProtectedRoute role={["admin", "recepcao"]} queueDisplay />} />
    <Route path="/atendimento/:id" element={<ProtectedRoute role="medico" medicalVisit />} />
    <Route path="/prontuarios" element={<ProtectedRoute role="medico" records />} />
    <Route path="/prontuarios/:id" element={<ProtectedRoute role="medico" record />} />
    {Object.entries(rolePaths).map(([role, path]) => <Route key={role} path={path} element={<ProtectedRoute role={role} />} />)}
    <Route path="*" element={<Navigate to="/" replace />} />
  </Routes></BrowserRouter>;
}
