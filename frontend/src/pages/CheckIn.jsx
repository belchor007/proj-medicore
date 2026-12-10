import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { todayInBrasilia } from "../services/agendaTime";

const statusLabels = { scheduled: "Agendada", confirmed: "Confirmada", arrived: "Paciente chegou", completed: "Concluída", cancelled: "Cancelada" };
const normalized = value => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

export default function CheckIn({ user }) {
  const path = user.role === "admin" ? "/admin" : "/recepcao";
  const [date, setDate] = useState(todayInBrasilia);
  const [loadedDate, setLoadedDate] = useState("");
  const [appointments, setAppointments] = useState([]);
  const [query, setQuery] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(null);
  const [listError, setListError] = useState("");
  const [message, setMessage] = useState("");
  const [actionError, setActionError] = useState("");
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    const timer = setInterval(() => setDate(todayInBrasilia()), 60000);
    return () => clearInterval(timer);
  }, []);
  useEffect(() => {
    let active = true;
    api.get("/appointments", { params: { date } }).then(({ data }) => {
      if (active) { setAppointments(data); setListError(""); setLoadedDate(date); }
    }).catch(() => { if (active) { setListError("Não foi possível carregar as consultas. Tente atualizar novamente."); setLoadedDate(date); } })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [date, revision]);

  function refresh() { setLoading(true); setRevision(value => value + 1); }
  async function checkIn(appointment) {
    setSaving(appointment.id); setMessage(""); setActionError("");
    try {
      const { data } = await api.post(`/appointments/${appointment.id}/check-in`);
      setAppointments(current => current.map(item => item.id === data.id ? data : item));
      setMessage(`Chegada de ${data.patient?.name || "paciente"} registrada.`);
    } catch (err) {
      setActionError(err.response?.status === 409 ? err.response.data.message : "Não foi possível registrar a chegada. Tente novamente.");
      refresh();
    } finally { setSaving(null); }
  }
  const pending = loading || loadedDate !== date;
  const filtered = appointments.filter(item => normalized(`${item.patient?.name || ""} ${item.doctor?.name || ""}`).includes(normalized(query.trim())));
  const waiting = appointments.filter(item => ["scheduled", "confirmed"].includes(item.status)).length;
  const arrived = appointments.filter(item => item.status === "arrived").length;
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to={path}><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to={path}>← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to={path}>Início</Link><span>/</span><strong>Check-in</strong></div>
      <div className="page-heading"><div><span className="eyebrow">RECEPÇÃO</span><h1>Boas-vindas começam aqui<span className="heading-dot">.</span></h1><p>Registre a chegada e acompanhe as consultas de hoje.</p></div><div className="heading-badge"><span>✦</span> Horário de Brasília</div></div>
      <div className="checkin-summary"><article><span>Consultas aguardando chegada</span><strong>{pending || listError ? "—" : waiting}</strong><small>Agendadas ou confirmadas</small></article><article><span>Chegadas registradas</span><strong>{pending || listError ? "—" : arrived}</strong><small>Situação atual na agenda</small></article><article><span>Data de hoje</span><strong className="checkin-date">{date.split("-").reverse().join("/")}</strong><small>Horário de Brasília</small></article></div>
      <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">ACOMPANHAMENTO</span><h2>Consultas de hoje</h2><p>Busque por paciente ou médico e registre a chegada.</p></div><button className="secondary" type="button" disabled={pending || saving !== null} onClick={refresh}>Atualizar</button></div>
        <div className="checkin-search"><label htmlFor="checkin-search">Buscar paciente ou médico</label><input id="checkin-search" value={query} placeholder="Digite um nome" onChange={event => setQuery(event.target.value)} /></div>
        {message && <p className="success notice" role="status">{message}</p>}{actionError && <p className="error notice" role="alert">{actionError}</p>}{listError && <p className="error notice" role="alert">{listError}</p>}
        {pending ? <p className="dashboard-empty" role="status">Carregando consultas...</p> : !listError && (filtered.length === 0 ? <div className="empty-state"><span>◷</span><p>{appointments.length === 0 ? "Nenhuma consulta para hoje." : "Nenhuma consulta encontrada para essa busca."}</p></div> : <div className="table-wrap"><table><thead><tr><th>Horário</th><th>Paciente</th><th>Médico</th><th>Situação</th><th><span className="sr-only">Ações</span></th></tr></thead><tbody>{filtered.map(item => <tr key={item.id}><td>{item.starts_at.slice(11, 16)}</td><td><span className="patient-name"><span className="avatar">{item.patient?.name?.charAt(0).toUpperCase() || "•"}</span>{item.patient?.name}</span></td><td>{item.doctor?.name}</td><td><span className={`appointment-status status-${item.status}`}>{statusLabels[item.status]}</span></td><td>{["scheduled", "confirmed"].includes(item.status) ? <button type="button" className="checkin-action" disabled={saving !== null} onClick={() => checkIn(item)}>{saving === item.id ? "Registrando..." : "Registrar chegada"}<span className="sr-only"> de {item.patient?.name}</span></button> : <span className="checkin-no-action">{item.status === "arrived" ? "Chegada registrada" : "—"}</span>}</td></tr>)}</tbody></table></div>)}
      </section><p className="checkin-footnote">As consultas canceladas e concluídas permanecem visíveis para acompanhamento. Esta tela não chama pacientes automaticamente.</p>
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
