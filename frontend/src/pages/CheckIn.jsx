import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { todayInBrasilia } from "../services/agendaTime";
import ReceptionDetails from "./ReceptionDetails";
import { statusLabels, ticketCategories } from "../services/appointmentStatus";

const normalized = value => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

export default function CheckIn({ user }) {
  const path = user.role === "admin" ? "/admin" : "/recepcao";
  const [date, setDate] = useState(todayInBrasilia);
  const [today, setToday] = useState(todayInBrasilia);
  const [loadedDate, setLoadedDate] = useState("");
  const [appointments, setAppointments] = useState([]);
  const [query, setQuery] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(null);
  const [listError, setListError] = useState("");
  const [message, setMessage] = useState("");
  const [actionError, setActionError] = useState("");
  const [revision, setRevision] = useState(0);
  const [selected, setSelected] = useState(null);
  const [categories, setCategories] = useState({});

  useEffect(() => {
    const timer = setInterval(() => setToday(todayInBrasilia()), 60000);
    return () => clearInterval(timer);
  }, []);
  useEffect(() => {
    let active = true, sequence = 0;
    const load = () => {
      const id = ++sequence;
      api.get(user.role === "recepcao" ? "/reception/appointments" : "/appointments", { params: { date } }).then(({ data }) => {
        if (active && id === sequence) { setAppointments(data); setListError(""); setLoadedDate(date); }
      }).catch(() => { if (active && id === sequence) { setListError("Não foi possível carregar as consultas. Tente atualizar novamente."); setLoadedDate(date); } })
        .finally(() => { if (active && id === sequence) setLoading(false); });
    };
    load();
    const timer = setInterval(load, 5000);
    return () => { active = false; clearInterval(timer); };
  }, [date, revision, user.role]);

  function refresh() { setLoading(true); setRevision(value => value + 1); }
  function selectPatient(id) {
    setSelected(id);
    setTimeout(() => document.getElementById("reception-details")?.scrollIntoView({ behavior: "smooth", block: "start" }), 0);
  }
  async function checkIn(appointment) {
    if (date < today && !window.confirm(`Confirma que ${appointment.patient?.name || "o paciente"} está presente hoje e precisa de uma senha?`)) return;
    setSaving(appointment.id); setMessage(""); setActionError("");
    try {
      const { data } = await api.post(`/appointments/${appointment.id}/check-in`, { category: categories[appointment.id] || appointment.queue_ticket?.category });
      setAppointments(current => current.map(item => item.id === data.id ? { ...item, ...data, patient: { ...item.patient, ...data.patient } } : item));
      setMessage(`Chegada registrada. Senha: ${data.queue_ticket?.code || "—"}.`);
      refresh();
    } catch (err) {
      setActionError(err.response?.status === 409 ? err.response.data.message : "Não foi possível registrar a chegada. Tente novamente.");
      refresh();
    } finally { setSaving(null); }
  }
  async function reissue(appointment) {
    if (!window.confirm(`Confirma que ${appointment.patient?.name || "o paciente"} está presente hoje? A senha anterior será substituída por uma senha de hoje.`)) return;
    setSaving(appointment.id); setMessage(""); setActionError("");
    try {
      const { data } = await api.post(`/reception/appointments/${appointment.id}/reissue-ticket`);
      setMessage(`Presença confirmada. Senha de hoje: ${data.code}.`); refresh();
    } catch (err) { setActionError(err.response?.data?.message || "Não foi possível renovar a senha."); refresh(); }
    finally { setSaving(null); }
  }
  async function noShow(appointment) {
    if (!window.confirm(`Registrar falta para ${appointment.patient?.name || "este paciente"}?`)) return;
    setSaving(appointment.id); setMessage(""); setActionError("");
    try {
      const { data } = await api.post(`/appointments/${appointment.id}/no-show`);
      setAppointments(current => current.map(item => item.id === data.id ? { ...item, ...data, patient: { ...item.patient, ...data.patient } } : item));
      setMessage("Falta registrada na agenda.");
      refresh();
    } catch (err) { setActionError(err.response?.data?.message || "Não foi possível registrar a falta."); refresh(); }
    finally { setSaving(null); }
  }
  const pending = loading || loadedDate !== date;
  const filtered = appointments.filter(item => normalized(`${item.patient?.name || ""} ${item.doctor?.name || ""}`).includes(normalized(query.trim())));
  const waiting = appointments.filter(item => ["scheduled", "confirmed", "rescheduled"].includes(item.status)).length;
  const arrived = appointments.filter(item => item.status === "arrived").length;
  const selectedAppointment = appointments.find(item => item.id === selected);
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to={path}><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to={path}>← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to={path}>Início</Link><span>/</span><strong>Check-in</strong></div>
      <div className="page-heading"><div><span className="eyebrow">RECEPÇÃO</span><h1>Boas-vindas começam aqui<span className="heading-dot">.</span></h1><p>Registre a chegada e acompanhe as consultas de hoje.</p></div><Link className="heading-badge" to="/painel-senhas" target="_blank" rel="noopener noreferrer"><span>✦</span> Abrir telão de senhas ↗</Link></div>
      <div className="checkin-summary"><article><span>Consultas aguardando chegada</span><strong>{pending || listError ? "—" : waiting}</strong><small>Agendadas ou confirmadas</small></article><article><span>Chegadas registradas</span><strong>{pending || listError ? "—" : arrived}</strong><small>Situação na data selecionada</small></article><article><span>Data selecionada</span><strong className="checkin-date">{date.split("-").reverse().join("/")}</strong><small>Horário de Brasília</small></article></div>
      <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">ACOMPANHAMENTO</span><h2>Consultas do dia</h2><p>Selecione uma data e abra um paciente para ver as opções.</p></div><button className="secondary" type="button" disabled={pending || saving !== null} onClick={refresh}>Atualizar</button></div>
        <div className="agenda-filter"><label>Data da consulta<input type="date" value={date} onChange={event => { if (event.target.value) { setDate(event.target.value); setSelected(null); setMessage(""); } }} /></label><button className="secondary" type="button" onClick={() => { setDate(today); setSelected(null); }}>Hoje</button></div>
        <div className="checkin-search"><label htmlFor="checkin-search">Buscar paciente ou médico</label><input id="checkin-search" value={query} placeholder="Digite um nome" onChange={event => setQuery(event.target.value)} /></div><p className="queue-warning">Emergências precisam de avaliação e atendimento clínico imediato; a senha não substitui a triagem.</p>
        {message && <p className="success notice" role="status">{message}</p>}{actionError && <p className="error notice" role="alert">{actionError}</p>}{listError && <p className="error notice" role="alert">{listError}</p>}
        {pending ? <p className="dashboard-empty" role="status">Carregando consultas...</p> : !listError && (filtered.length === 0 ? <div className="empty-state"><span>◷</span><p>{appointments.length === 0 ? "Nenhuma consulta nesta data." : "Nenhuma consulta encontrada para essa busca."}</p></div> : <div className="table-wrap"><table><thead><tr><th>Horário</th><th>Paciente</th><th>Médico</th><th>Situação</th><th>Ações / senha</th></tr></thead><tbody>{filtered.map(item => {
          const canIssue = date === today && ["scheduled", "confirmed", "rescheduled", "no_show"].includes(item.status) || date <= today && item.status === "arrived" && !item.queue_ticket;
          const canMarkAbsent = date <= today && ["scheduled", "confirmed", "rescheduled"].includes(item.status);
          const canReissue = user.role === "recepcao" && item.status === "arrived" && item.queue_ticket?.status === "waiting" && item.queue_ticket?.queue_date < today;
          return <tr key={item.id}><td>{item.starts_at.slice(11, 16)}</td><td>{user.role === "recepcao" ? <button type="button" className="text-button" aria-pressed={selected === item.id} onClick={() => selectPatient(item.id)}>{item.patient?.name} · abrir</button> : <span className="patient-name"><span className="avatar">{item.patient?.name?.charAt(0).toUpperCase() || "•"}</span>{item.patient?.name}</span>}</td><td>{item.doctor?.name}</td><td><span className={`appointment-status status-${item.status}`}>{item.queue_ticket?.status === "called" ? "Chamado" : statusLabels[item.status]}</span></td><td><div className="queue-row-actions">{item.queue_ticket && <strong>Senha {item.queue_ticket.code}</strong>}{canIssue && <><label><span className="sr-only">Categoria de {item.patient?.name}</span><select value={categories[item.id] || item.queue_ticket?.category || ""} disabled={Boolean(item.queue_ticket)} onChange={event => setCategories(current => ({ ...current, [item.id]: event.target.value }))}><option value="">Categoria da senha</option>{Object.entries(ticketCategories).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label><button type="button" className="checkin-action" disabled={saving !== null || !(categories[item.id] || item.queue_ticket?.category)} onClick={() => checkIn(item)}>{saving === item.id ? "Registrando..." : item.status === "arrived" ? "Gerar senha hoje" : item.queue_ticket ? "Registrar chegada e retornar à fila" : "Registrar chegada e gerar senha"}</button></>}{canReissue && <button type="button" className="secondary checkin-action" disabled={saving !== null} onClick={() => reissue(item)}>Confirmar presença e renovar senha</button>}{canMarkAbsent && <button type="button" className="text-button" disabled={saving !== null} onClick={() => noShow(item)}>Marcar falta</button>}{!canIssue && !canMarkAbsent && !item.queue_ticket && <span className="checkin-no-action">—</span>}</div></td></tr>;
        })}</tbody></table></div>)}
        {!pending && !listError && user.role === "recepcao" && selectedAppointment && <ReceptionDetails key={`${selectedAppointment.id}-${selectedAppointment.charge?.version || 0}`} appointment={selectedAppointment} onUpdated={text => { setMessage(text); refresh(); }} />}
      </section><p className="checkin-footnote">As consultas canceladas e concluídas permanecem visíveis para acompanhamento. Esta tela não chama pacientes automaticamente.</p>
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
