import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { todayInBrasilia } from "../services/agendaTime";

const statusLabels = { scheduled: "Agendada", confirmed: "Confirmada", arrived: "Paciente chegou", completed: "Concluída", cancelled: "Cancelada" };
const paths = { admin: "/admin", medico: "/medico", recepcao: "/recepcao" };
const empty = { patient_id: "", doctor_id: "", starts_at: "", ends_at: "", status: "scheduled" };
const localInput = value => value.slice(0, 16).replace(" ", "T");

export default function Appointments({ currentUser }) {
  const canEdit = currentUser.role !== "medico";
  const [date, setDate] = useState(todayInBrasilia);
  const [appointments, setAppointments] = useState([]);
  const [patients, setPatients] = useState([]);
  const [doctors, setDoctors] = useState([]);
  const [form, setForm] = useState(empty);
  const [editing, setEditing] = useState(null);
  const [loading, setLoading] = useState(true);
  const [optionsError, setOptionsError] = useState("");
  const [listError, setListError] = useState("");
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [saving, setSaving] = useState(false);
  const [revision, setRevision] = useState(0);

  useEffect(() => {
    if (!canEdit) return;
    let active = true;
    Promise.all([api.get("/patients"), api.get("/appointment-doctors")]).then(([patientResponse, doctorResponse]) => {
      if (active) { setPatients(patientResponse.data); setDoctors(doctorResponse.data); }
    }).catch(() => { if (active) setOptionsError("Não foi possível carregar pacientes e médicos. Recarregue a página para tentar novamente."); });
    return () => { active = false; };
  }, [canEdit]);

  useEffect(() => {
    let active = true;
    api.get("/appointments", { params: { date } }).then(({ data }) => {
      if (active) { setAppointments(data); setListError(""); }
    }).catch(() => { if (active) setListError("Não foi possível carregar a agenda. Tente novamente."); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [date, revision]);

  function edit(appointment) {
    setEditing(appointment);
    setForm({ patient_id: String(appointment.patient_id), doctor_id: String(appointment.doctor_id), starts_at: localInput(appointment.starts_at), ends_at: localInput(appointment.ends_at), status: appointment.status });
    setError(""); setMessage("");
    window.scrollTo({ top: 0, behavior: "smooth" });
  }
  function clear() { setForm(empty); setEditing(null); setError(""); }
  async function save(event) {
    event.preventDefault(); setSaving(true); setError(""); setMessage("");
    try {
      if (editing) await api.put(`/appointments/${editing.id}`, form);
      else await api.post("/appointments", form);
      const savedDate = form.starts_at.slice(0, 10);
      setMessage(editing ? "Consulta atualizada." : "Consulta agendada.");
      clear(); setLoading(true); setDate(savedDate); setRevision(value => value + 1);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors).flat().join(" ") : "Não foi possível salvar a consulta. Tente novamente.");
    } finally { setSaving(false); }
  }
  const missingDoctor = editing && !doctors.some(doctor => doctor.id === editing.doctor_id);
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to={paths[currentUser.role]}><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{currentUser.name}</span><Link className="back-link" to={paths[currentUser.role]}>← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to={paths[currentUser.role]}>Início</Link><span>/</span><strong>Agenda</strong></div>
      <div className="page-heading"><div><span className="eyebrow">AGENDA DE CONSULTAS</span><h1>Tempo para cuidar<span className="heading-dot">.</span></h1><p>{canEdit ? "Organize os atendimentos da clínica em um só lugar." : "Acompanhe seus atendimentos por dia."}</p></div><div className="heading-badge"><span>✦</span> Horários de Brasília</div></div>
      {canEdit && <section className="user-form patient-form"><div className="section-heading"><div className="section-icon">◷</div><div><span className="section-kicker">AGENDA</span><h2>{editing ? "Editar consulta" : "Nova consulta"}</h2><p>Selecione o paciente, o médico e o horário.</p></div></div>
        <form onSubmit={save}><div className="form-grid patient-grid">
          <label>Paciente<select required value={form.patient_id} onChange={e => setForm({ ...form, patient_id: e.target.value })}><option value="">Selecione um paciente</option>{patients.map(patient => <option key={patient.id} value={patient.id}>{patient.name} · {patient.cpf}</option>)}</select></label>
          <label>Médico<select required value={form.doctor_id} onChange={e => setForm({ ...form, doctor_id: e.target.value })}><option value="">Selecione um médico</option>{missingDoctor && <option value={editing.doctor_id}>{editing.doctor?.name} (inativo)</option>}{doctors.map(doctor => <option key={doctor.id} value={doctor.id}>{doctor.name}</option>)}</select></label>
          <label>Situação<select value={form.status} onChange={e => setForm({ ...form, status: e.target.value })}>{Object.entries(statusLabels).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
          <label>Início<input required type="datetime-local" value={form.starts_at} onChange={e => setForm({ ...form, starts_at: e.target.value })} /></label>
          <label>Fim<input required type="datetime-local" value={form.ends_at} onChange={e => setForm({ ...form, ends_at: e.target.value })} /></label>
        </div><p className="agenda-note">Os horários seguem o horário de Brasília. Consultas canceladas permanecem no histórico.</p>
          {optionsError && <p className="error notice" role="alert">{optionsError}</p>}{error && <p className="error notice" role="alert">{error}</p>}{message && <p className="success notice" role="status">{message}</p>}
          <div className="actions form-actions"><button disabled={saving || Boolean(optionsError)}>{saving ? "Salvando..." : editing ? "Salvar alterações" : "Agendar consulta"}</button>{editing && <button type="button" className="secondary" onClick={clear}>Cancelar edição</button>}</div>
        </form></section>}
      <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">PROGRAMAÇÃO</span><h2>{canEdit ? "Consultas do dia" : "Minha agenda"}</h2><p>Selecione uma data para consultar os atendimentos. Os horários são de Brasília.</p></div></div>
        <div className="agenda-filter"><label>Data<input type="date" value={date} onChange={e => { if (e.target.value) { setLoading(true); setDate(e.target.value); } }} /></label><button type="button" className="secondary" onClick={() => { setLoading(true); setRevision(value => value + 1); }}>Atualizar</button></div>
        {listError && <p className="error notice" role="alert">{listError}</p>}
        {loading ? <p>Carregando agenda...</p> : !listError && (appointments.length === 0 ? <div className="empty-state"><span>◷</span><p>Nenhuma consulta para esta data.</p></div> : <div className="table-wrap"><table><thead><tr><th>Horário</th><th>Paciente</th>{canEdit && <th>Médico</th>}<th>Situação</th><th><span className="sr-only">Ações</span></th></tr></thead><tbody>{appointments.map(appointment => <tr key={appointment.id}><td>{appointment.starts_at.slice(11, 16)} – {appointment.ends_at.slice(11, 16)}{appointment.ends_at.slice(0, 10) !== appointment.starts_at.slice(0, 10) && <small> (até {appointment.ends_at.slice(0, 10).split("-").reverse().join("/")})</small>}</td><td>{appointment.patient?.name}</td>{canEdit && <td>{appointment.doctor?.name}</td>}<td><span className={`appointment-status status-${appointment.status}`}>{statusLabels[appointment.status]}</span></td><td>{canEdit ? <button className="secondary table-button" onClick={() => edit(appointment)}>Editar<span className="sr-only"> consulta de {appointment.patient?.name}</span></button> : <Link className="visit-link" to={`/atendimento/${appointment.id}`}>Abrir atendimento<span className="sr-only"> de {appointment.patient?.name}</span> →</Link>}</td></tr>)}</tbody></table></div>)}
      </section>
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
