import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import api from "../services/api";

const categories = { history: "Histórico clínico", allergies: "Alergias", medications: "Medicamentos", exams: "Exames", plan: "Conduta", other: "Outras informações" };
const dateTime = value => new Intl.DateTimeFormat("pt-BR", { dateStyle: "short", timeStyle: "short", timeZone: "America/Sao_Paulo" }).format(new Date(value));
const visitDate = value => `${value.slice(8, 10)}/${value.slice(5, 7)}/${value.slice(0, 4)} às ${value.slice(11, 16)}`;

function Pagination({ result, onPage, disabled }) {
  if (!result || result.last_page <= 1) return null;
  return <div className="record-pagination"><button type="button" className="secondary" disabled={disabled || result.current_page <= 1} onClick={() => onPage(result.current_page - 1)}>Anterior</button><span>Página {result.current_page} de {result.last_page}</span><button type="button" className="secondary" disabled={disabled || result.current_page >= result.last_page} onClick={() => onPage(result.current_page + 1)}>Próxima</button></div>;
}

export default function MedicalRecord({ user }) {
  const { id } = useParams();
  const [data, setData] = useState(null);
  const [entriesPage, setEntriesPage] = useState(1);
  const [notesPage, setNotesPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [category, setCategory] = useState("");
  const [content, setContent] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [saveError, setSaveError] = useState("");
  const [message, setMessage] = useState("");

  useEffect(() => {
    let active = true;
    api.get(`/medical-records/${id}`, { params: { entries_page: entriesPage, notes_page: notesPage } }).then(response => {
      if (active) { setData(response.data); setError(""); }
    }).catch(err => { if (active) { setData(null); setError(err.response?.status === 404 || err.response?.status === 403 ? "Prontuário não encontrado ou sem acesso." : "Não foi possível carregar o prontuário. Tente novamente."); } })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [id, entriesPage, notesPage, revision]);

  async function save(event) {
    event.preventDefault();
    if (saving || !category || !content.trim()) return;
    setSaving(true); setSaveError(""); setMessage("");
    try {
      await api.post(`/medical-records/${id}/entries`, { category, content });
      setCategory(""); setContent(""); setMessage("Registro incluído no prontuário.");
      setLoading(true); setEntriesPage(1); setRevision(value => value + 1);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setSaveError(errors ? Object.values(errors).flat().join(" ") : err.response?.status === 404 || err.response?.status === 403 ? "Prontuário não encontrado ou sem acesso." : "Não foi possível salvar o registro. Tente novamente.");
    } finally { setSaving(false); }
  }
  function changePage(setter, value) { setLoading(true); setter(value); }
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to="/medico"><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to="/prontuarios">← <span>Voltar aos prontuários</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to="/medico">Início</Link><span>/</span><Link to="/prontuarios">Prontuários</Link><span>/</span><strong>Paciente</strong></div><div className="page-heading"><div><span className="eyebrow">ÁREA MÉDICA</span><h1>Prontuário<span className="heading-dot">.</span></h1><p>Seus registros e evoluções vinculados a este paciente.</p></div></div>
      {loading ? <p role="status">Carregando prontuário...</p> : !data ? <section className="user-list"><p className="error" role="alert">{error}</p><Link to="/prontuarios">Voltar aos prontuários</Link></section> : <>
        <section className="user-form patient-form"><div className="section-heading"><div className="section-icon">✚</div><div><span className="section-kicker">PACIENTE</span><h2>{data.patient.name}</h2><p>{data.patient.birth_date ? `Nascimento: ${data.patient.birth_date.slice(0, 10).split("-").reverse().join("/")}` : "Data de nascimento não informada"}</p></div></div></section>
        <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">HISTÓRICO</span><h2>Registros do prontuário</h2><p>Informações incluídas por você. Corrija informações acrescentando um novo registro.</p></div></div>
          {data.entries.data.length === 0 ? <div className="empty-state"><span>✳</span><p>Nenhum registro adicionado por você.</p></div> : <div className="clinical-notes">{data.entries.data.map(entry => <article className="clinical-note" key={entry.id}><div><strong>{categories[entry.category] || "Registro"} · {user.name}</strong><time dateTime={entry.created_at}>{dateTime(entry.created_at)} · Brasília</time></div><p>{entry.content}</p></article>)}</div>}
          <Pagination result={data.entries} disabled={saving} onPage={value => changePage(setEntriesPage, value)} />
          <form className="clinical-form" onSubmit={save}><label htmlFor="record-category">Tipo de registro</label><select id="record-category" required value={category} onChange={event => setCategory(event.target.value)}><option value="">Selecione uma categoria</option>{Object.entries(categories).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select><label htmlFor="record-content">Informações</label><textarea id="record-content" required rows={6} maxLength={10000} value={content} onChange={event => setContent(event.target.value)} placeholder="Escreva o registro..." /><small>O registro não poderá ser editado ou excluído após ser incluído.</small>{saveError && <p className="error notice" role="alert">{saveError}</p>}{message && <p className="success notice" role="status">{message}</p>}<div className="actions"><button disabled={saving || !category || !content.trim()}>{saving ? "Salvando..." : "Adicionar registro"}</button></div></form>
        </section>
        <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">CONSULTAS</span><h2>Suas evoluções em atendimentos</h2><p>Registros adicionados por você nos atendimentos deste paciente.</p></div></div>{data.notes.data.length === 0 ? <div className="empty-state"><span>◷</span><p>Nenhuma evolução de atendimento registrada por você.</p></div> : <div className="clinical-notes">{data.notes.data.map(note => <article className="clinical-note" key={note.id}><div><strong>Consulta em {visitDate(note.starts_at)}</strong><time dateTime={note.created_at}>Registrado em {dateTime(note.created_at)} · Brasília</time></div><p>{note.content}</p><Link className="visit-link" to={`/atendimento/${note.appointment_id}`}>Abrir atendimento →</Link></article>)}</div>}<Pagination result={data.notes} disabled={saving} onPage={value => changePage(setNotesPage, value)} /></section>
      </>}
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
