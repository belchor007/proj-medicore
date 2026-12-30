import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { todayInBrasilia } from "../services/agendaTime";
import { calendarDays, dateLabel, monthLabel, shiftMonth } from "../services/calendar";
import { statusLabels } from "../services/appointmentStatus";

const paths = { admin: "/admin", medico: "/medico", recepcao: "/recepcao" };
const weekdays = ["Dom", "Seg", "Ter", "Qua", "Qui", "Sex", "Sáb"];
const emptyForm = day => ({ patient_id: "", doctor_id: "", procedure_name: "", start_date: day, start_time: "", end_date: day, end_time: "", status: "scheduled" });

export default function Appointments({ currentUser }) {
  const canEdit = currentUser.role !== "medico";
  const [date, setDate] = useState(todayInBrasilia);
  const [month, setMonth] = useState(() => date.slice(0, 7));
  const [monthResult, setMonthResult] = useState(null);
  const [dayResult, setDayResult] = useState(null);
  const [revision, setRevision] = useState(0);
  const [patients, setPatients] = useState([]);
  const [doctors, setDoctors] = useState([]);
  const [optionsReady, setOptionsReady] = useState(false);
  const [optionsError, setOptionsError] = useState("");
  const [form, setForm] = useState(() => emptyForm(date));
  const [editorOpen, setEditorOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [saving, setSaving] = useState(false);
  const [cancelling, setCancelling] = useState(null);
  const [error, setError] = useState("");
  const [actionError, setActionError] = useState("");
  const [message, setMessage] = useState("");

  useEffect(() => {
    if (!canEdit) return;
    let active = true;
    Promise.all([api.get("/patients"), api.get("/appointment-doctors")]).then(([p, d]) => {
      if (active) { setPatients(p.data); setDoctors(d.data); setOptionsReady(true); }
    }).catch(() => { if (active) setOptionsError("Não foi possível carregar pacientes e médicos. Recarregue a página para tentar novamente."); });
    return () => { active = false; };
  }, [canEdit]);

  useEffect(() => {
    let active = true, sequence = 0;
    const load = () => {
      const id = ++sequence;
      api.get("/appointments/calendar", { params: { month } }).then(({ data }) => {
        if (active && id === sequence) setMonthResult({ month, revision, items: data, error: false });
      }).catch(() => { if (active && id === sequence) setMonthResult({ month, revision, items: [], error: true }); });
    };
    load();
    const timer = setInterval(load, 10000);
    return () => { active = false; clearInterval(timer); };
  }, [month, revision]);

  useEffect(() => {
    let active = true, sequence = 0;
    const load = () => {
      const id = ++sequence;
      api.get("/appointments", { params: { date } }).then(({ data }) => {
        if (active && id === sequence) setDayResult({ date, revision, items: data, error: false });
      }).catch(() => { if (active && id === sequence) setDayResult({ date, revision, items: [], error: true }); });
    };
    load();
    const timer = setInterval(load, 5000);
    return () => { active = false; clearInterval(timer); };
  }, [date, revision]);

  const monthLoading = !monthResult || monthResult.month !== month || monthResult.revision !== revision;
  const dayLoading = !dayResult || dayResult.date !== date || dayResult.revision !== revision;
  const counts = Object.fromEntries((monthLoading || monthResult.error ? [] : monthResult.items).map(item => [item.date, Number(item.total)]));
  const appointments = dayLoading || dayResult.error ? [] : dayResult.items;

  function selectDay(day) {
    setDate(day); setMonth(day.slice(0, 7));
    setForm(current => ({ ...current, start_date: day, end_date: current.start_date === current.end_date ? day : current.end_date }));
    setError(""); setActionError(""); setMessage("");
  }
  function moveMonth(offset) {
    const target = shiftMonth(month, offset);
    selectDay(`${target}-01`);
  }
  function create() {
    setEditing(null); setForm(emptyForm(date)); setEditorOpen(true); setError(""); setMessage("");
    setTimeout(() => document.getElementById("appointment-editor")?.scrollIntoView({ behavior: "smooth", block: "start" }), 0);
  }
  function edit(appointment) {
    setEditing(appointment);
    setForm({ patient_id: String(appointment.patient_id), doctor_id: String(appointment.doctor_id), procedure_name: appointment.procedure_name || "", start_date: appointment.starts_at.slice(0, 10), start_time: appointment.starts_at.slice(11, 16), end_date: appointment.ends_at.slice(0, 10), end_time: appointment.ends_at.slice(11, 16), status: appointment.status });
    setEditorOpen(true); setError(""); setMessage("");
    setTimeout(() => document.getElementById("appointment-editor")?.scrollIntoView({ behavior: "smooth", block: "start" }), 0);
  }
  function closeEditor() { setEditorOpen(false); setEditing(null); setForm(emptyForm(date)); setError(""); }
  async function save(event) {
    event.preventDefault();
    if (saving) return;
    setSaving(true); setError(""); setMessage("");
    const payload = { patient_id: form.patient_id, doctor_id: form.doctor_id, procedure_name: form.procedure_name.trim() || null, starts_at: `${form.start_date}T${form.start_time}`, ends_at: `${form.end_date}T${form.end_time}`, status: form.status };
    try {
      const response = editing ? await api.put(`/appointments/${editing.id}`, { ...payload, expected: { patient_id: editing.patient_id, doctor_id: editing.doctor_id, starts_at: editing.starts_at.slice(0, 16).replace(" ", "T"), ends_at: editing.ends_at.slice(0, 16).replace(" ", "T"), status: editing.status } }) : await api.post("/appointments", payload);
      const savedDate = form.start_date;
      setMessage(response.status === 202 ? response.data.message : editing ? "Consulta atualizada com sucesso." : "Consulta agendada com sucesso.");
      setEditorOpen(false); setEditing(null); setForm(emptyForm(savedDate));
      setDate(savedDate); setMonth(savedDate.slice(0, 7)); setRevision(value => value + 1);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors).flat().join(" ") : err.response?.status === 409 ? err.response.data.message : "Não foi possível salvar a consulta. Tente novamente.");
    } finally { setSaving(false); }
  }
  async function cancel(appointment) {
    if (!window.confirm(`Solicitar o cancelamento da consulta de ${appointment.patient?.name || "este paciente"}? A consulta só será cancelada após aprovação do responsável do seu setor.`)) return;
    setCancelling(appointment.id); setError(""); setActionError(""); setMessage("");
    try {
      const response = await api.patch(`/appointments/${appointment.id}/cancel`);
      if (editing?.id === appointment.id) closeEditor();
      setMessage(response.status === 202 ? "Cancelamento enviado para aprovação. A consulta ainda não foi cancelada." : "Consulta já cancelada. Ela permanece no histórico."); setRevision(value => value + 1);
    } catch (err) {
      setActionError(err.response?.status === 409 ? err.response.data.message || "Não foi possível cancelar esta consulta." : "Não foi possível cancelar a consulta. Tente novamente.");
      setRevision(value => value + 1);
    } finally { setCancelling(null); }
  }
  const missingDoctor = editing && !doctors.some(doctor => doctor.id === editing.doctor_id);
  const busy = saving || cancelling !== null;
  const availableStatuses = !editing ? ["scheduled", "confirmed"] : editing.status === "completed" ? ["completed"] : editing.status === "not_attended" ? ["not_attended"] : editing.status === "arrived" ? ["arrived", "cancelled"] : editing.status === "no_show" ? ["no_show", "cancelled"] : editing.status === "rescheduled" ? ["rescheduled", "confirmed", "cancelled"] : ["scheduled", "confirmed", "cancelled"];
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to={paths[currentUser.role]}><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{currentUser.name}</span><Link className="back-link" to={paths[currentUser.role]}>← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content calendar-page"><div className="breadcrumb"><Link to={paths[currentUser.role]}>Início</Link><span>/</span><strong>Agenda</strong></div>
      <div className="page-heading calendar-page-heading"><div><span className="eyebrow">AGENDA DE CONSULTAS</span><h1>Tempo para cuidar<span className="heading-dot">.</span></h1><p>{canEdit ? "Visualize o mês e organize os atendimentos." : "Acompanhe seus atendimentos por dia."}</p></div><div className="heading-badge"><span>✦</span> Horários de Brasília</div></div>
      {message && <p className="success notice" role="status">{message}</p>}{actionError && <p className="error notice" role="alert">{actionError}</p>}
      <div className="calendar-layout"><section className="calendar-panel" aria-label="Calendário de consultas"><div className="calendar-heading"><div><span className="section-kicker">VISÃO MENSAL</span><h2>Calendário</h2></div><button type="button" className="calendar-today" onClick={() => selectDay(todayInBrasilia())}>Hoje</button></div>
        <div className="calendar-month-nav"><button type="button" className="calendar-nav-button" aria-label="Mês anterior" onClick={() => moveMonth(-1)}>‹</button><h3 aria-live="polite">{monthLabel(month)}</h3><button type="button" className="calendar-nav-button" aria-label="Próximo mês" onClick={() => moveMonth(1)}>›</button></div>
        <div className="calendar-grid calendar-weekdays" aria-hidden="true">{weekdays.map(day => <span key={day}>{day}</span>)}</div>
        <div className="calendar-grid calendar-days">{calendarDays(month).map((day, index) => day ? <button key={day} type="button" className={`calendar-day ${day === date ? "is-selected" : ""} ${day === todayInBrasilia() ? "is-today" : ""}`} aria-pressed={day === date} aria-label={`${dateLabel(day)}${monthLoading || monthResult?.error ? "" : counts[day] ? `, ${counts[day]} ${counts[day] === 1 ? "consulta" : "consultas"}` : ", sem consultas"}`} onClick={() => selectDay(day)}><span>{Number(day.slice(8))}</span>{Boolean(counts[day]) && <span className="calendar-dot" aria-hidden="true" />}</button> : <span key={`blank-${index}`} />)}</div>
        <div className="calendar-legend"><span className="calendar-dot" /> Dias com consultas <span>·</span> Horário de Brasília</div>
        {monthLoading ? <p className="calendar-loading" role="status">Carregando indicadores...</p> : monthResult.error && <div className="calendar-loading" role="alert">Não foi possível carregar os indicadores. <button type="button" className="text-button" onClick={() => setRevision(value => value + 1)}>Tentar novamente</button></div>}
      </section>
      <section className="calendar-panel calendar-day-panel"><div className="calendar-heading day-heading"><div><span className="section-kicker">PROGRAMAÇÃO DO DIA</span><h2>Consultas</h2><p className="selected-date">{dateLabel(date)}</p></div>{canEdit && <button type="button" className="calendar-add" onClick={create} disabled={busy}>＋ <span>Agendar consulta</span></button>}</div>
        <div className="day-toolbar"><span>{dayLoading || dayResult?.error ? "Consultas do dia" : `${appointments.length} ${appointments.length === 1 ? "consulta" : "consultas"}`}</span><button type="button" className="text-button" onClick={() => setRevision(value => value + 1)} disabled={busy}>↻ Atualizar</button></div>
        {dayLoading ? <p className="calendar-day-empty" role="status">Carregando consultas...</p> : dayResult.error ? <div className="calendar-day-empty" role="alert"><p>Não foi possível carregar as consultas deste dia.</p><button type="button" className="secondary" onClick={() => setRevision(value => value + 1)}>Tentar novamente</button></div> : appointments.length === 0 ? <div className="calendar-day-empty"><div className="calendar-empty-icon">◷</div><strong>Nenhuma consulta neste dia</strong><p>{canEdit ? "Selecione um dia e agende um paciente." : "Seus atendimentos aparecerão aqui."}</p></div> : <div className="calendar-appointments">{appointments.map(appointment => <article className="calendar-appointment" key={appointment.id}><div className="appointment-line"><div className="appointment-time"><strong>{appointment.starts_at.slice(11, 16)}</strong><small>até {appointment.ends_at.slice(11, 16)}{appointment.ends_at.slice(0, 10) !== appointment.starts_at.slice(0, 10) && ` (${appointment.ends_at.slice(8, 10)}/${appointment.ends_at.slice(5, 7)})`}</small></div><div className="appointment-person"><strong>{appointment.patient?.name || "Paciente"}</strong><small>{canEdit ? appointment.doctor?.name || "Médico" : "Seu atendimento"}{appointment.queue_ticket?.code ? ` · ${appointment.queue_ticket.code}` : ""}</small></div><span className={`appointment-status status-${appointment.status}`}>{appointment.queue_ticket?.status === "called" ? "Chamado" : statusLabels[appointment.status]}</span></div><div className="appointment-actions">{canEdit ? <><button type="button" className="text-button" disabled={busy} onClick={() => edit(appointment)}>{appointment.status === "cancelled" ? "Editar" : "Remarcar / editar"}</button>{!["cancelled", "completed"].includes(appointment.status) && <button type="button" className="text-button cancel-appointment" disabled={busy} onClick={() => cancel(appointment)}>{cancelling === appointment.id ? "Cancelando..." : "Cancelar consulta"}</button>}</> : <Link className="visit-link" to={`/atendimento/${appointment.id}`}>Abrir atendimento →</Link>}</div></article>)}</div>}
      </section></div>
      {canEdit && editorOpen && <section id="appointment-editor" className="user-form patient-form calendar-editor"><div className="section-heading"><div className="section-icon">◷</div><div><span className="section-kicker">{editing ? "REMARCAÇÃO E EDIÇÃO" : "NOVO AGENDAMENTO"}</span><h2>{editing ? "Editar consulta" : "Agendar paciente"}</h2><p>Selecione o paciente, o médico e os horários da consulta.</p></div></div>
        <form onSubmit={save}><div className="form-grid patient-grid">
          <label>Paciente<select required value={form.patient_id} onChange={e => setForm({ ...form, patient_id: e.target.value })}><option value="">Selecione um paciente</option>{patients.map(patient => <option key={patient.id} value={patient.id}>{patient.name} · {patient.cpf}</option>)}</select></label>
          <label>Médico<select required value={form.doctor_id} onChange={e => setForm({ ...form, doctor_id: e.target.value })}><option value="">Selecione um médico</option>{missingDoctor && <option value={editing.doctor_id}>{editing.doctor?.name} (inativo)</option>}{doctors.map(doctor => <option key={doctor.id} value={doctor.id}>{doctor.name}</option>)}</select></label>
          <label>Exame ou atendimento<input maxLength={150} value={form.procedure_name} onChange={e => setForm({ ...form, procedure_name: e.target.value })} placeholder="Ex.: consulta ou nome do exame" /></label>
          <label>Situação<select value={form.status} onChange={e => setForm({ ...form, status: e.target.value })}>{availableStatuses.map(value => <option key={value} value={value}>{statusLabels[value]}</option>)}</select></label>
          <label>Data de início<input required type="date" value={form.start_date} onChange={e => { const value = e.target.value; setForm(current => ({ ...current, start_date: value, end_date: current.start_date === current.end_date ? value : current.end_date })); }} /></label>
          <label>Horário de início<input required type="time" value={form.start_time} onChange={e => setForm({ ...form, start_time: e.target.value })} /></label>
          <label>Data de término<input required type="date" value={form.end_date} onChange={e => setForm({ ...form, end_date: e.target.value })} /></label>
          <label>Horário de término<input required type="time" value={form.end_time} onChange={e => setForm({ ...form, end_time: e.target.value })} /></label>
        </div><p className="agenda-note">Os horários seguem Brasília. Consultas canceladas permanecem no histórico.</p>
          {optionsError && <p className="error notice" role="alert">{optionsError}</p>}{error && <p className="error notice" role="alert">{error}</p>}
          <div className="actions form-actions"><button disabled={busy || !optionsReady}>{saving ? "Salvando..." : editing ? "Salvar alterações" : "Agendar consulta"}</button><button type="button" className="secondary" disabled={busy} onClick={closeEditor}>Fechar</button></div>
        </form></section>}
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
