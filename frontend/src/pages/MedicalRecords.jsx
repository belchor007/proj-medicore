import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";

export default function MedicalRecords({ user }) {
  const [query, setQuery] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [result, setResult] = useState(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    let active = true;
    api.get("/medical-records", { params: { search, page } }).then(({ data }) => {
      if (active) { setResult(data); setError(""); }
    }).catch(() => { if (active) { setResult(null); setError("Não foi possível carregar os pacientes. Tente novamente."); } })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [search, page, revision]);

  function searchPatients(event) {
    event.preventDefault();
    const next = query.trim();
    setLoading(true);
    if (next !== search || page !== 1) { setPage(1); setSearch(next); }
    else setRevision(value => value + 1);
  }
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to="/medico"><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to="/medico">← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to="/medico">Início</Link><span>/</span><strong>Prontuários</strong></div><div className="page-heading"><div><span className="eyebrow">ÁREA MÉDICA</span><h1>Prontuários<span className="heading-dot">.</span></h1><p>Consulte seus registros e evoluções por paciente.</p></div></div>
      <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">SEUS PACIENTES</span><h2>Encontre um paciente</h2><p>São exibidos pacientes com consultas vinculadas a você ou registros que você criou.</p></div></div>
        <form className="patient-search" onSubmit={searchPatients}><label><span className="sr-only">Buscar por nome ou CPF</span><input value={query} maxLength={100} placeholder="Buscar por nome ou CPF" onChange={event => setQuery(event.target.value)} /></label><button disabled={loading}>Buscar</button></form>
        {error && <p className="error notice" role="alert">{error}</p>}{loading ? <p role="status">Carregando pacientes...</p> : !error && (result?.data.length === 0 ? <div className="empty-state"><span>✳</span><p>Nenhum paciente encontrado.</p></div> : <><div className="table-wrap"><table><thead><tr><th>Paciente</th><th>CPF</th><th><span className="sr-only">Ações</span></th></tr></thead><tbody>{result?.data.map(patient => <tr key={patient.id}><td><span className="patient-name"><span className="avatar">{patient.name.charAt(0).toUpperCase()}</span>{patient.name}</span></td><td>{patient.cpf}</td><td><Link className="visit-link" to={`/prontuarios/${patient.id}`}>Abrir prontuário<span className="sr-only"> de {patient.name}</span> →</Link></td></tr>)}</tbody></table></div><div className="record-pagination"><button type="button" className="secondary" disabled={page <= 1} onClick={() => { setLoading(true); setPage(page - 1); }}>Anterior</button><span>Página {result?.current_page} de {result?.last_page}</span><button type="button" className="secondary" disabled={page >= result?.last_page} onClick={() => { setLoading(true); setPage(page + 1); }}>Próxima</button></div></>)}
      </section>
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
