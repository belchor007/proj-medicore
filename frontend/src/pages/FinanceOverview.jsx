import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { todayInBrasilia } from "../services/agendaTime";
import { formatMoney } from "../services/money";
import { paymentMethodLabel } from "../services/paymentMethods";
import PaymentCorrection from "./PaymentCorrection";
import { statusLabels } from "../services/appointmentStatus";

export default function FinanceOverview() {
  const [month, setMonth] = useState(() => todayInBrasilia().slice(0, 7));
  const [page, setPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [result, setResult] = useState(null);
  const [error, setError] = useState(false);
  useEffect(() => {
    let active = true, sequence = 0;
    const load = () => {
      const request = ++sequence;
      api.get("/finance/dashboard", { params: { month, page } }).then(({ data }) => {
        if (active && sequence === request) { setResult({ month, page, data }); setError(false); }
      }).catch(() => { if (active && sequence === request) { setResult(null); setError(true); } });
    };
    load();
    const timer = setInterval(load, 15000);
    window.addEventListener("focus", load);
    return () => { active = false; clearInterval(timer); window.removeEventListener("focus", load); };
  }, [month, page, revision]);
  const data = result?.month === month && result?.page === page ? result.data : null;
  return <><div className="dashboard-heading"><div><span className="section-kicker">ACOMPANHAMENTO FINANCEIRO</span><h2>Visão dos atendimentos</h2><p>Valores por mês da consulta · atualização automática a cada 15 segundos.</p></div><label className="finance-month">Mês dos atendimentos<input type="month" value={month} onChange={event => { if (event.target.value) { setMonth(event.target.value); setPage(1); setError(false); } }} /></label></div>
    {error && <p className="error notice" role="alert">Não foi possível carregar o financeiro. <button className="text-button" type="button" onClick={() => { setError(false); setRevision(value => value + 1); }}>Tentar novamente</button></p>}
    <div className="dashboard-metrics finance-metrics"><article className="metric-card"><div className="metric-top"><span>Recebido</span><span className="metric-icon tone-teal">✓</span></div><strong>{data ? formatMoney(data.summary.paid_cents) : "—"}</strong><small>Pagamentos confirmados pela recepção</small></article><article className="metric-card"><div className="metric-top"><span>A receber</span><span className="metric-icon tone-amber">◷</span></div><strong>{data ? formatMoney(data.summary.pending_cents) : "—"}</strong><small>Valores registrados e ainda não pagos</small></article><article className="metric-card"><div className="metric-top"><span>Sem valor</span><span className="metric-icon tone-blue">!</span></div><strong>{data ? data.summary.unpriced_count : "—"}</strong><small>Consultas que precisam de valor</small></article></div>
    <section className="dashboard-panel finance-panel"><div className="panel-heading"><div><span className="section-kicker">DETALHAMENTO</span><h2>Atendimentos do mês</h2><p>A recepção registra os valores e confirma os pagamentos.</p></div><div className="finance-panel-links"><Link to="/aprovacoes">Solicitações ↗</Link><Link to="/assistente">Assistente de IA ↗</Link></div></div>
      {!data && !error ? <p className="dashboard-empty" role="status">Carregando financeiro...</p> : data && (data.appointments.data.length === 0 ? <div className="dashboard-empty"><strong>Nenhum atendimento nesta página</strong><p>Os atendimentos cadastrados aparecem aqui.</p>{page > 1 && <button className="secondary" onClick={() => setPage(1)}>Voltar à primeira página</button>}</div> : <><div className="table-wrap finance-table"><table><thead><tr><th>Data / horário</th><th>Paciente</th><th>Médico</th><th>Valor</th><th>Pagamento</th><th>Forma de pagamento</th></tr></thead><tbody>{data.appointments.data.map(item => <tr key={item.id}><td>{item.starts_at.slice(0, 10).split("-").reverse().join("/")} · {item.starts_at.slice(11, 16)}</td><td>{item.patient_name}<small className="finance-payment-date">{statusLabels[item.appointment_status] || "Situação não informada"}</small></td><td>{item.doctor_name}</td><td>{item.amount_cents === null ? "—" : formatMoney(Number(item.amount_cents))}</td><td><span className={`appointment-status ${item.payment_status === "paid" ? "finance-paid" : "finance-pending"}`}>{item.payment_status === "paid" ? "Pago" : item.payment_status === "pending" ? "Pendente" : "Sem valor"}</span>{item.paid_at && <small className="finance-payment-date">Confirmado em {new Intl.DateTimeFormat("pt-BR", { dateStyle: "short", timeStyle: "short", timeZone: "America/Sao_Paulo" }).format(new Date(`${item.paid_at.replace(" ", "T")}Z`))} · Brasília</small>}</td><td>{item.payment_status === "paid" ? <>{paymentMethodLabel(item.payment_method)}<PaymentCorrection key={`${item.id}-${item.charge_version}`} appointmentId={item.id} version={item.charge_version} currentMethod={item.payment_method} /></> : "—"}</td></tr>)}</tbody></table></div><div className="record-pagination"><button className="secondary" disabled={page <= 1} onClick={() => setPage(value => value - 1)}>Anterior</button><span>Página {data.appointments.current_page} de {data.appointments.last_page}</span><button className="secondary" disabled={page >= data.appointments.last_page} onClick={() => setPage(value => value + 1)}>Próxima</button></div></>)}
      <p className="finance-note">Os totais correspondem ao mês da consulta, não ao mês do recebimento, e não representam lucro. Consultas canceladas sem pagamento ficam fora dos totais; pagamentos confirmados de consultas canceladas permanecem em recebido. Estornos e pagamentos parciais não são suportados nesta versão.</p>
    </section></>;
}
