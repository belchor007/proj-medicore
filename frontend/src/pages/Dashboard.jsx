import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import api from "../services/api";
import { todayInBrasilia } from "../services/agendaTime";
import { dashboardStats } from "../services/dashboardStats";

const statuses = { scheduled: "Agendada", confirmed: "Confirmada", arrived: "Paciente chegou", completed: "Concluída", cancelled: "Cancelada" };
const areas = {
  admin: { title: "Administração", description: "Uma visão geral para acompanhar a rotina da clínica.", shortcuts: [
    { label: "Agenda de consultas", detail: "Acompanhe os atendimentos", path: "/agenda", icon: "calendar" },
    { label: "Pacientes", detail: "Consulte e atualize cadastros", path: "/pacientes", icon: "patients" },
    { label: "Check-in", detail: "Registre a chegada de pacientes", path: "/check-in", icon: "check" },
    { label: "Usuários e permissões", detail: "Gerencie os acessos da equipe", path: "/admin/usuarios", icon: "team" },
    { label: "Configurações da clínica", detail: "Em breve", icon: "settings" },
  ] },
  medico: { title: "Área médica", description: "Sua agenda e os cuidados do dia, em um só lugar.", shortcuts: [
    { label: "Minha agenda", detail: "Veja seus atendimentos", path: "/agenda", icon: "calendar" },
    { label: "Pacientes", detail: "Consulte os cadastros", path: "/pacientes", icon: "patients" },
    { label: "Prontuários", detail: "Acompanhe os registros dos pacientes", path: "/prontuarios", icon: "records" },
  ] },
  recepcao: { title: "Recepção", description: "Tudo que você precisa para organizar os atendimentos.", shortcuts: [
    { label: "Agenda de consultas", detail: "Agende e acompanhe consultas", path: "/agenda", icon: "calendar" },
    { label: "Cadastro de pacientes", detail: "Cadastre e atualize informações", path: "/pacientes", icon: "patients" },
    { label: "Check-in", detail: "Registre a chegada de pacientes", path: "/check-in", icon: "check" },
  ] },
  financeiro: { title: "Financeiro", description: "Seu espaço para acompanhar as finanças da clínica.", shortcuts: [
    { label: "Contas a receber", detail: "Em breve", icon: "wallet" },
    { label: "Pagamentos", detail: "Em breve", icon: "check" },
    { label: "Relatórios", detail: "Em breve", icon: "chart" },
  ] },
};
const paths = {
  calendar: <><rect x="3" y="5" width="18" height="16" rx="3" /><path d="M7 3v4M17 3v4M3 10h18M8 14h3M8 17h3" /></>,
  patients: <><circle cx="10" cy="8" r="3" /><path d="M4 20v-1a6 6 0 0 1 12 0v1M17 5a3 3 0 0 1 0 6M19 14a5 5 0 0 1 2 4v2" /></>,
  team: <><circle cx="12" cy="8" r="3" /><path d="M5 20a7 7 0 0 1 14 0M4 8h2M18 8h2" /></>,
  settings: <><circle cx="12" cy="12" r="3" /><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2" /></>,
  records: <><rect x="5" y="3" width="14" height="18" rx="2" /><path d="M9 8h6M9 12h6M9 16h4" /></>,
  check: <><circle cx="12" cy="12" r="9" /><path d="m8 12 3 3 5-6" /></>,
  wallet: <><rect x="3" y="6" width="18" height="14" rx="3" /><path d="M3 9V7a3 3 0 0 1 3-3h11M15 13h6M16 13v1" /></>,
  chart: <><path d="M4 20V10M10 20V4M16 20v-7M22 20H2" /></>,
  assistant: <><rect x="4" y="6" width="16" height="14" rx="4" /><path d="M12 3v3M8 12h.01M16 12h.01M9 16h6M2 12h2M20 12h2" /></>,
};
function Icon({ name }) { return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{paths[name]}</svg>; }

function formatDay(date) {
  const [year, month, day] = date.split("-");
  return `${day}/${month}/${year}`;
}

export default function Dashboard({ user }) {
  const navigate = useNavigate();
  const area = areas[user.role];
  const shortcuts = [{ label: "Assistente de IA", detail: "Tire dúvidas do seu setor", path: "/assistente", icon: "assistant" }, ...area.shortcuts];
  const hasAgenda = user.role !== "financeiro";
  const [date, setDate] = useState(todayInBrasilia);
  const [appointments, setAppointments] = useState([]);
  const [loading, setLoading] = useState(hasAgenda);
  const [loadedDate, setLoadedDate] = useState("");
  const [error, setError] = useState(false);
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    const timer = setInterval(() => setDate(todayInBrasilia()), 60000);
    return () => clearInterval(timer);
  }, []);
  useEffect(() => {
    if (!hasAgenda) return;
    let active = true;
    api.get("/appointments", { params: { date } }).then(({ data }) => {
      if (active) { setAppointments(data); setError(false); setLoadedDate(date); }
    }).catch(() => { if (active) { setError(true); setLoadedDate(date); } })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [date, hasAgenda, revision]);

  async function logout() {
    try { await api.post("/logout"); } catch { /* Encerra a sessão local mesmo sem conexão. */ }
    localStorage.removeItem("medicore_token");
    localStorage.removeItem("medicore_user");
    navigate("/", { replace: true });
  }
  const stats = dashboardStats(appointments);
  const metrics = [
    { label: "Consultas do dia", value: stats.total, detail: "Exclui as canceladas", icon: "calendar", tone: "teal" },
    { label: "Confirmadas", value: stats.confirmed, detail: "Marcadas como confirmadas", icon: "check", tone: "blue" },
    { label: "Pacientes chegaram", value: stats.arrived, detail: "Marcados na agenda", icon: "patients", tone: "amber" },
    { label: "Concluídas", value: stats.completed, detail: "Atendimentos finalizados", icon: "records", tone: "purple" },
  ];
  const pending = loading || loadedDate !== date;
  return <div className="dashboard-shell"><header className="app-header dashboard-header"><span className="brand dashboard-brand"><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></span><div className="dashboard-header-right"><span className="dashboard-profile"><span className="dashboard-profile-avatar">{user.name.charAt(0).toUpperCase()}</span><span><strong>{user.name}</strong><small>{area.title}</small></span></span><button className="secondary dashboard-logout" onClick={logout}>Sair</button></div></header>
    <main className="dashboard-main"><div className="dashboard-topline"><span className="dashboard-location"><span>⌂</span> Início <span>/</span> Visão geral</span><span className="dashboard-date">◷ &nbsp;{formatDay(date)} <span>· Brasília</span></span></div>
      <section className="dashboard-welcome"><div className="welcome-content"><span className="welcome-overline"><span>✦</span> {area.title.toUpperCase()}</span><h1>Olá, {user.name.split(" ")[0]}<span>.</span></h1><p>{area.description}</p>{hasAgenda && <Link className="welcome-link" to="/agenda">Acessar agenda <span>↗</span></Link>}</div><div className="welcome-decoration" aria-hidden="true"><div className="decoration-ring ring-one" /><div className="decoration-ring ring-two" /><div className="decoration-cross">✚</div><div className="decoration-star">✦</div></div></section>
      {hasAgenda ? <><div className="dashboard-heading"><div><span className="section-kicker">ACOMPANHAMENTO</span><h2>Visão do dia</h2><p>{user.role === "medico" ? "Resumo dos seus atendimentos de hoje." : "Resumo das consultas da clínica hoje."}</p></div><span className="dashboard-live"><span /> Dados da agenda</span></div>
        <div className="dashboard-metrics">{metrics.map(metric => <article className="metric-card" key={metric.label}><div className="metric-top"><span>{metric.label}</span><div className={`metric-icon tone-${metric.tone}`}><Icon name={metric.icon} /></div></div><strong>{pending || error ? "—" : metric.value}</strong><small>{metric.detail}</small></article>)}</div>
        <div className="dashboard-panels"><section className="dashboard-panel dashboard-schedule"><div className="panel-heading"><div><span className="section-kicker">SUA PROGRAMAÇÃO</span><h2>Consultas de hoje</h2><p>Horários de Brasília · {formatDay(date)}</p></div><Link to="/agenda">Ver agenda <span>→</span></Link></div>
          {pending ? <p className="dashboard-empty" role="status">Carregando consultas...</p> : error ? <div className="dashboard-empty" role="alert"><p>Não foi possível carregar a agenda.</p><button className="secondary" onClick={() => { setLoading(true); setRevision(value => value + 1); }}>Tentar novamente</button></div> : appointments.length === 0 ? <div className="dashboard-empty"><div className="empty-icon"><Icon name="calendar" /></div><strong>Nenhuma consulta para hoje</strong><p>Quando houver atendimentos, eles aparecerão aqui.</p></div> : <div className="schedule-items">{appointments.slice(0, 5).map(item => <div className="schedule-row" key={item.id}><span className="schedule-time">{item.starts_at.slice(11, 16)}</span><span className="schedule-avatar">{item.patient?.name?.charAt(0).toUpperCase() || "•"}</span><span className="schedule-person"><strong>{item.patient?.name || "Paciente"}</strong><small>{user.role === "medico" ? "Seu atendimento" : item.doctor?.name || "Médico"}</small></span><span className={`appointment-status status-${item.status}`}>{statuses[item.status]}</span></div>)}{appointments.length > 5 && <p className="schedule-more">Mais {appointments.length - 5} consulta(s) na agenda.</p>}</div>}
        </section><section className="dashboard-panel dashboard-shortcuts"><div className="panel-heading"><div><span className="section-kicker">SEU ESPAÇO</span><h2>Acesso rápido</h2><p>O que você precisa está aqui.</p></div></div><div className="shortcut-list">{shortcuts.map(item => item.path ? <Link className="shortcut-row" key={item.label} to={item.path}><span className="shortcut-icon"><Icon name={item.icon} /></span><span><strong>{item.label}</strong><small>{item.detail}</small></span><span className="shortcut-arrow">↗</span></Link> : <div className="shortcut-row shortcut-disabled" key={item.label}><span className="shortcut-icon"><Icon name={item.icon} /></span><span><strong>{item.label}</strong><small>{item.detail}</small></span><span className="coming-soon">Em breve</span></div>)}</div></section></div>
      </> : <><div className="dashboard-heading"><div><span className="section-kicker">SEU ESPAÇO</span><h2>Área financeira</h2><p>As funcionalidades financeiras estão em desenvolvimento.</p></div></div><section className="dashboard-panel dashboard-shortcuts"><div className="shortcut-list">{shortcuts.map(item => item.path ? <Link className="shortcut-row" key={item.label} to={item.path}><span className="shortcut-icon"><Icon name={item.icon} /></span><span><strong>{item.label}</strong><small>{item.detail}</small></span><span className="shortcut-arrow">↗</span></Link> : <div className="shortcut-row shortcut-disabled" key={item.label}><span className="shortcut-icon"><Icon name={item.icon} /></span><span><strong>{item.label}</strong><small>{item.detail}</small></span><span className="coming-soon">Em breve</span></div>)}</div></section></>}
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
