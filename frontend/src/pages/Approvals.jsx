import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { formatMoney } from "../services/money";
import { paymentMethodLabel } from "../services/paymentMethods";

const paths = { admin: "/admin", medico: "/medico", recepcao: "/recepcao", financeiro: "/financeiro" };
const labels = { clinic_settings: "Configurações da clínica", patient_identity: "Alteração de cadastro do paciente", patient_delete: "Exclusão de paciente", user_security: "Alteração de acesso de usuário", appointment_cancel: "Cancelamento de consulta", appointment_assignment: "Troca de paciente ou médico", charge_amount: "Alteração de valor pendente", payment_method: "Correção da forma de pagamento" };
const fieldLabels = { name: "Nome", cpf: "CPF", birth_date: "Nascimento", phone: "Telefone", email: "E-mail", address: "Endereço", postal_code: "CEP", address_number: "Número", address_complement: "Complemento", gender: "Gênero", health_insurance: "Convênio", health_insurance_ans_id: "Registro ANS", health_insurance_number: "Carteirinha" };
const clinicLabels = { name: "Nome da clínica", legal_name: "Razão social", cnpj: "CNPJ", phone: "Telefone", email: "E-mail", postal_code: "CEP", address: "Endereço", address_number: "Número", address_complement: "Complemento", district: "Bairro", city: "Cidade", state: "UF" };
const shown = value => value === null || value === "" || value === undefined ? "Não informado" : String(value);

function Details({ item }) {
  const d = item.details;
  if (item.kind === "clinic_settings") return <><p>Alterações propostas para a clínica. O nome será exibido nos painéis e no telão.</p><ul>{Object.keys(d.after).filter(key => (d.before[key] ?? null) !== (d.after[key] ?? null)).map(key => <li key={key}>{clinicLabels[key] || key}: {shown(d.before[key])} → {shown(d.after[key])}</li>)}</ul></>;
  if (item.kind === "patient_delete") return <p>Excluir paciente #{item.subject_id} · {d.before.name}. A exclusão só ocorrerá se o cadastro continuar sem consultas vinculadas.</p>;
  if (item.kind === "user_security") return <><p>Conta #{item.subject_id} · {d.before.name}{d.password_change ? " · redefinição de senha solicitada" : ""}.</p><ul>{["name", "email", "role", "is_active", "is_sector_manager"].filter(key => key in d.after && d.before[key] !== d.after[key]).map(key => <li key={key}>{({ name: "Nome", email: "E-mail", role: "Perfil", is_active: "Ativa", is_sector_manager: "Responsável" })[key]}: {shown(d.before[key])} → {shown(d.after[key])}</li>)}</ul></>;
  if (item.kind === "patient_identity") return <><p>Paciente: {item.patient_name || `#${item.subject_id}`} · os campos enviados serão alterados juntos.</p><ul>{Object.keys(d.after).filter(key => (d.before[key] ?? null) !== (d.after[key] ?? null)).map(key => <li key={key}>{fieldLabels[key] || key}: {shown(d.before[key])} → {shown(d.after[key])}</li>)}</ul></>;
  if (item.kind === "appointment_cancel") return <><p>Consulta #{item.subject_id} · paciente {item.patient_name || `#${d.before.patient_id}`} · médico {item.doctor_name || `#${d.before.doctor_id}`} · {d.before.starts_at?.slice(0, 16).replace("T", " ")} (Brasília).</p>{d.charge_status === "paid" && <p>Pagamento confirmado: {formatMoney(d.charge_amount_cents)}. O cancelamento não realiza estorno.</p>}</>;
  if (item.kind === "appointment_assignment") return <p>Consulta #{item.subject_id} · paciente {item.patient_name || `#${d.before.patient_id}`} → {item.new_patient_name || `#${d.patient_id}`} · médico {item.doctor_name || `#${d.before.doctor_id}`} → {item.new_doctor_name || `#${d.doctor_id}`}.</p>;
  if (item.kind === "charge_amount") return <p>Consulta #{item.subject_id} · paciente {item.patient_name || `#${d.patient_id}`} · valor: {formatMoney(d.before_cents)} → {formatMoney(d.amount_cents)}.</p>;
  if (item.kind === "payment_method") return <p>Consulta #{item.subject_id} · paciente {item.patient_name || `#${d.patient_id}`} · forma: {paymentMethodLabel(d.before_method)} → {paymentMethodLabel(d.payment_method)}.</p>;
  return <p>Solicitação #{item.id}</p>;
}

export default function Approvals({ user }) {
  const [result, setResult] = useState(null);
  const [page, setPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(null);
  const [message, setMessage] = useState("");
  useEffect(() => {
    let active = true;
    api.get("/approvals", { params: { page } }).then(({ data }) => { if (active) { setResult({ page, data }); setError(""); } })
      .catch(() => { if (active) { setResult(null); setError("Não foi possível carregar as solicitações."); } });
    return () => { active = false; };
  }, [page, revision]);
  async function decide(item, action) {
    if (!window.confirm(`${action === "approve" ? "Aprovar" : "Rejeitar"} esta solicitação?`)) return;
    setBusy(item.id); setMessage(""); setError("");
    try { await api.post(`/approvals/${item.id}/${action}`); setMessage(action === "approve" ? "Solicitação aprovada e alteração aplicada." : "Solicitação rejeitada. Nenhuma alteração foi aplicada."); setRevision(value => value + 1); }
    catch (err) { setError(err.response?.data?.message || "Não foi possível decidir a solicitação."); }
    finally { setBusy(null); }
  }
  const data = result?.page === page ? result.data : null;
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to={paths[user.role]}><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to={paths[user.role]}>← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content"><div className="page-heading"><div><span className="eyebrow">SEU SETOR</span><h1>Solicitações<span className="heading-dot">.</span></h1><p>{user.is_sector_manager ? "Acompanhe as solicitações do seu setor e decida as de outras pessoas." : "Acompanhe suas solicitações de alterações sensíveis."}</p></div></div>
      <section className="user-list patient-list"><div className="list-heading"><div><h2>Histórico de solicitações</h2><p>As alterações só são aplicadas após aprovação de outro responsável ativo do mesmo setor.</p></div><button type="button" className="secondary" onClick={() => setRevision(value => value + 1)}>Atualizar</button></div>
        {error && <p className="error notice" role="alert">{error}</p>}{message && <p className="success notice" role="status">{message}</p>}
        {!data && !error ? <p role="status">Carregando...</p> : data && (data.data.length === 0 ? <div className="empty-state"><p>Nenhuma solicitação nesta página.</p></div> : <div className="approval-list">{data.data.map(item => <article className="clinical-note approval-item" key={item.id}><div><strong>{labels[item.kind] || "Solicitação"} · #{item.id}</strong><span className={`appointment-status ${item.status === "rejected" ? "status-cancelled" : ""}`}>{item.status === "pending" ? "Pendente" : item.status === "approved" ? "Aprovada" : "Rejeitada"}</span></div><p>Solicitada por {item.requester_name}{item.decided_by_name ? ` · Decidida por ${item.decided_by_name}` : ""}</p><Details item={item} />{item.status === "pending" && user.is_sector_manager && item.requester_id !== user.id && <div className="actions"><button type="button" disabled={busy !== null} onClick={() => decide(item, "approve")}>Aprovar</button><button type="button" className="secondary" disabled={busy !== null} onClick={() => decide(item, "reject")}>Rejeitar</button></div>}{item.status === "pending" && item.requester_id === user.id && <p>Outra pessoa responsável do seu setor deve decidir sua solicitação.</p>}</article>)}</div>)}
        {data && data.last_page > 1 && <div className="record-pagination"><button className="secondary" disabled={page <= 1} onClick={() => setPage(value => value - 1)}>Anterior</button><span>Página {data.current_page} de {data.last_page}</span><button className="secondary" disabled={page >= data.last_page} onClick={() => setPage(value => value + 1)}>Próxima</button></div>}
      </section>
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
