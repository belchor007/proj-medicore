import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import api from "../services/api";
import { statusLabels } from "../services/appointmentStatus";

const formatMoment = value => new Intl.DateTimeFormat("pt-BR", { dateStyle: "short", timeStyle: "short", timeZone: "America/Sao_Paulo" }).format(new Date(value));

export default function MedicalVisit({ user }) {
  const { id } = useParams();
  const [visit, setVisit] = useState(null);
  const [notes, setNotes] = useState([]);
  const [queueOutcomes, setQueueOutcomes] = useState([]);
  const [content, setContent] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");

  useEffect(() => {
    let active = true;
    api.get(`/appointments/${id}/clinical-notes`).then(({ data }) => {
      if (active) { setVisit(data.appointment); setNotes(data.notes); setQueueOutcomes(data.queue_outcomes || []); }
    }).catch(err => {
      if (active) setError(err.response?.status === 403 ? "Você não tem acesso a este atendimento." : "Não foi possível carregar o atendimento. Tente novamente.");
    }).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [id]);

  async function addNote(event) {
    event.preventDefault();
    if (!content.trim() || saving) return;
    setError(""); setMessage(""); setSaving(true);
    try {
      const { data } = await api.post(`/appointments/${id}/clinical-notes`, { content });
      setNotes(current => [...current, data]); setContent(""); setMessage("Evolução registrada.");
    } catch (err) { setError(err.response?.status === 409 ? err.response.data.message : "Não foi possível registrar a evolução. Tente novamente."); }
    finally { setSaving(false); }
  }
  async function complete() {
    if (!window.confirm("Concluir este atendimento? As evoluções registradas não poderão ser alteradas.")) return;
    setError(""); setMessage(""); setSaving(true);
    try {
      await api.post(`/appointments/${id}/complete`);
      setVisit(current => ({ ...current, status: "completed" })); setMessage("Atendimento concluído.");
    } catch (err) { setError(err.response?.status === 409 ? err.response.data.message : "Não foi possível concluir o atendimento. Tente novamente."); }
    finally { setSaving(false); }
  }
  const ticket = visit?.queueTicket || visit?.queue_ticket;
  const canWrite = visit && (visit.status === "completed" || visit.status === "arrived" && ticket?.status === "called" && Number(ticket.called_by) === Number(user.id));
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to="/medico"><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to="/agenda">← <span>Voltar à agenda</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to="/medico">Início</Link><span>/</span><Link to="/agenda">Agenda</Link><span>/</span><strong>Atendimento</strong></div>
      <div className="page-heading"><div><span className="eyebrow">ÁREA MÉDICA</span><h1>Atendimento<span className="heading-dot">.</span></h1><p>Registre e acompanhe as evoluções desta consulta.</p></div></div>
      {loading ? <p role="status">Carregando atendimento...</p> : !visit ? <section className="user-list"><p className="error" role="alert">{error}</p><Link to="/agenda">Voltar à agenda</Link></section> : <>
        <section className="user-form patient-form"><div className="section-heading"><div className="section-icon">✚</div><div><span className="section-kicker">CONSULTA</span><h2>{visit.patient?.name}</h2><p>{visit.starts_at.slice(0, 10).split("-").reverse().join("/")} às {visit.starts_at.slice(11, 16)} · Horário de Brasília</p><p>{ticket?.code ? `Senha ${ticket.code} · ` : ""}Exame / atendimento: {visit.procedure_name || "Não informado"}</p></div><span className={`appointment-status status-${visit.status}`}>{statusLabels[visit.status]}</span></div>{visit.patient?.id && <p className="record-visit-link"><Link to={`/prontuarios/${visit.patient.id}`}>Ver prontuário do paciente →</Link></p>}</section>
        {queueOutcomes.length > 0 && <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">HISTÓRICO DA CHAMADA</span><h2>Chamadas encerradas sem atendimento</h2></div></div><div className="clinical-notes">{queueOutcomes.map(item => <article className="clinical-note" key={item.id}><div><strong>{item.outcome === "no_show" ? "Paciente não compareceu" : "Outro motivo"}</strong><time dateTime={item.created_at}>{formatMoment(item.created_at)} · Brasília</time></div><p>{item.observation}</p></article>)}</div></section>}
        <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">REGISTROS DO ATENDIMENTO</span><h2>Evoluções</h2><p>As evoluções são permanentes; correções devem ser acrescentadas como uma nova anotação.</p></div></div>
          {notes.length === 0 ? <div className="empty-state"><span>✳</span><p>Nenhuma evolução registrada neste atendimento.</p></div> : <div className="clinical-notes">{notes.map(note => <article className="clinical-note" key={note.id}><div><strong>{user.name}</strong><time dateTime={note.created_at}>{formatMoment(note.created_at)} · Brasília</time></div><p>{note.content}</p></article>)}</div>}
          {canWrite ? <form className="clinical-form" onSubmit={addNote}><label htmlFor="clinical-note">{visit.status === "completed" ? "Nova complementação" : "Nova evolução"}</label><textarea id="clinical-note" rows={6} maxLength={10000} required value={content} onChange={event => setContent(event.target.value)} placeholder="Escreva uma evolução para este atendimento..." /><small>Após registrar, o texto não poderá ser editado ou excluído.</small><div className="actions"><button disabled={saving || !content.trim()}>{saving ? "Aguarde..." : "Registrar evolução"}</button>{visit.status === "arrived" && <button type="button" className="secondary" disabled={saving || notes.length === 0 || Boolean(content.trim())} title={content.trim() ? "Registre ou limpe a evolução antes de concluir" : ""} onClick={complete}>Concluir atendimento</button>}</div>{visit.status === "arrived" && notes.length === 0 && <small>Registre ao menos uma evolução para concluir o atendimento.</small>}</form> : <p className="clinical-hint">{visit.status === "arrived" ? ticket ? "Chame esta senha pela fila no painel médico antes de iniciar." : "Peça à recepção para gerar a senha deste paciente." : "A recepção precisa registrar a chegada do paciente e gerar a senha."} <Link to="/medico">Ir ao painel médico</Link></p>}
          {error && <p className="error notice" role="alert">{error}</p>}{message && <p className="success notice" role="status">{message}</p>}
        </section></>}
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
