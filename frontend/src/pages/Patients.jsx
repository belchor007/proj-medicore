import { useEffect, useMemo, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import operators from "../data/operadoras-ans.json";
import { lookupCep } from "../services/cep";

const empty = { name: "", cpf: "", birth_date: "", phone: "", email: "", gender: "", address: "", postal_code: "", address_number: "", address_complement: "", health_insurance: "", health_insurance_ans_id: "", health_insurance_number: "" };
const paths = { admin: "/admin", medico: "/medico", recepcao: "/recepcao" };
const genders = ["Masculino", "Feminino", "Prefiro não informar"];
const display = operator => operator.trade ? `${operator.trade} — ${operator.name} · ANS ${operator.id}` : `${operator.name} · ANS ${operator.id}`;
const normalize = value => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

export default function Patients({ currentUser }) {
  const canEdit = currentUser.role !== "medico";
  const [patients, setPatients] = useState([]);
  const [form, setForm] = useState(empty);
  const [selected, setSelected] = useState(null);
  const [search, setSearch] = useState("");
  const [operatorSearch, setOperatorSearch] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [listError, setListError] = useState("");
  const [message, setMessage] = useState("");
  const [addressOpen, setAddressOpen] = useState(false);
  const [cepRequest, setCepRequest] = useState(null);
  const [cepStatus, setCepStatus] = useState("");

  const matches = useMemo(() => {
    const query = normalize(operatorSearch.trim());
    return operators.filter(op => !query || normalize(display(op)).includes(query) || op.id === form.health_insurance_ans_id)
      .sort((a, b) => display(a).localeCompare(display(b), "pt-BR"));
  }, [operatorSearch, form.health_insurance_ans_id]);

  useEffect(() => {
    let active = true;
    api.get("/patients").then(({ data }) => { if (active) setPatients(data); })
      .catch(() => { if (active) setListError("Não foi possível carregar os pacientes."); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  useEffect(() => {
    if (!cepRequest) return;
    const controller = new AbortController();
    let active = true;
    let timedOut = false;
    let timeout;
    const timer = setTimeout(async () => {
      timeout = setTimeout(() => { timedOut = true; controller.abort(); }, 8000);
      try {
        const address = await lookupCep(cepRequest.cep, { signal: controller.signal });
        if (!active) return;
        setForm(current => current.postal_code.replace(/\D/g, "") === cepRequest.cep && current.address === cepRequest.originalAddress ? { ...current, address } : current);
        setCepStatus("CEP encontrado. Confira o endereço.");
      } catch (err) {
        if (!active) return;
        setCepStatus(err.message === "not_found" ? "CEP não encontrado. Preencha o endereço manualmente." : timedOut || err.name !== "AbortError" ? "Não foi possível consultar o CEP. Preencha o endereço manualmente." : "");
      } finally { clearTimeout(timeout); }
    }, 500);
    return () => { active = false; clearTimeout(timer); clearTimeout(timeout); controller.abort(); };
  }, [cepRequest]);

  async function load(term) {
    setLoading(true); setListError("");
    try { const { data } = await api.get("/patients", { params: { search: term } }); setPatients(data); }
    catch { setListError("Não foi possível carregar os pacientes. Tente novamente."); }
    finally { setLoading(false); }
  }
  function select(patient) {
    setCepRequest(null); setCepStatus("");
    setSelected(patient.id);
    setForm(Object.fromEntries(Object.keys(empty).map(key => [key, patient[key] ?? ""])));
    setAddressOpen(Boolean(patient.address || patient.postal_code || patient.address_number || patient.address_complement));
    setOperatorSearch(""); setError(""); setMessage("");
    window.scrollTo({ top: 0, behavior: "smooth" });
  }
  function clear() { setCepRequest(null); setCepStatus(""); setSelected(null); setForm(empty); setAddressOpen(false); setOperatorSearch(""); setError(""); }
  function changeCep(value) {
    const digits = value.replace(/\D/g, "").slice(0, 8);
    const formatted = digits.length > 5 ? `${digits.slice(0, 5)}-${digits.slice(5)}` : digits;
    setForm(current => ({ ...current, postal_code: formatted }));
    setCepRequest(digits.length === 8 ? { cep: digits, originalAddress: form.address } : null);
    setCepStatus(digits.length === 8 ? "Consultando CEP..." : "");
  }
  async function save(event) {
    event.preventDefault(); setSaving(true); setError(""); setMessage("");
    try {
      const response = selected ? await api.put(`/patients/${selected}`, form) : await api.post("/patients", form);
      setMessage(response.status === 202 ? "Alterações enviadas para aprovação; o cadastro ainda não foi alterado." : selected ? "Paciente atualizado com sucesso." : "Paciente cadastrado com sucesso.");
      clear(); await load(search);
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors).flat().join(" ") : err.response?.data?.message || "Não foi possível salvar o cadastro. Tente novamente.");
    } finally { setSaving(false); }
  }
  function input(key, label, options = {}) {
    return <label className={options.className || ""}>{label}{options.required && <span className="required"> *</span>}<input type={options.type || "text"} required={options.required} maxLength={options.max || 255} readOnly={!canEdit} placeholder={options.placeholder} value={form[key]} onChange={e => setForm({ ...form, [key]: e.target.value })} />{options.hint && <small>{options.hint}</small>}</label>;
  }
  function chooseOperator(id) {
    if (id === "legacy") return;
    const op = operators.find(item => item.id === id);
    setForm({ ...form, health_insurance_ans_id: op?.id || "", health_insurance: op ? (op.trade || op.name) : "" });
  }
  const legacy = form.health_insurance && (!form.health_insurance_ans_id || !operators.some(op => op.id === form.health_insurance_ans_id));
  const selectedOperator = legacy ? "legacy" : form.health_insurance_ans_id;
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to={paths[currentUser.role]}><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{currentUser.name}</span><Link className="back-link" to={paths[currentUser.role]}>← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to={paths[currentUser.role]}>Início</Link><span>/</span><strong>Pacientes</strong></div>
      <div className="page-heading"><div><span className="eyebrow">GESTÃO DE PACIENTES</span><h1>Cuidar começa aqui<span className="heading-dot">.</span></h1><p>{canEdit ? "Todas as informações importantes, em um só lugar." : "Consulte as informações cadastradas pela equipe."}</p></div><div className="heading-badge"><span>✦</span> Cuidado em cada detalhe</div></div>
      {(canEdit || selected) && <section className="user-form patient-form"><div className="section-heading"><div className="section-icon">✚</div><div><span className="section-kicker">CADASTRO DE PACIENTES</span><h2>{selected ? canEdit ? "Editar paciente" : "Dados do paciente" : "Novo paciente"}</h2><p>{selected && canEdit ? "Alterações de identificação, contato e convênio exigem aprovação do responsável do seu setor." : "Preencha as informações para manter o cadastro atualizado."}</p></div><span className="required-note">* Campos obrigatórios</span></div>
        <form onSubmit={save}><div className="form-block"><div className="block-title"><div><h3>Dados pessoais</h3><p>Informações básicas para identificação</p></div></div><div className="form-grid patient-grid">
          {input("name", "Nome completo", { required: true, placeholder: "Nome do paciente" })}{input("cpf", "CPF", { required: true, max: 14, placeholder: "000.000.000-00" })}{input("birth_date", "Data de nascimento", { type: "date" })}{input("phone", "Celular com WhatsApp", { type: "tel", max: 30, placeholder: "(00) 00000-0000" })}{input("email", "E-mail", { type: "email", placeholder: "nome@exemplo.com" })}<label>Gênero<select value={form.gender} disabled={!canEdit} onChange={e => setForm({ ...form, gender: e.target.value })}><option value="">Selecione uma opção</option>{form.gender && !genders.includes(form.gender) && <option value={form.gender}>{form.gender} (cadastro anterior)</option>}{genders.map(gender => <option key={gender} value={gender}>{gender}</option>)}</select></label>
        </div></div>
        <div className="address-panel"><button className="address-toggle" type="button" aria-expanded={addressOpen} aria-controls="patient-address" onClick={() => setAddressOpen(!addressOpen)}><span className="address-icon">⌂</span><span><strong>Endereço</strong></span><span className={`chevron ${addressOpen ? "open" : ""}`}>⌄</span></button>
          {addressOpen && <div id="patient-address" className="form-grid address-fields"><label>CEP<input inputMode="numeric" autoComplete="postal-code" maxLength={9} readOnly={!canEdit} placeholder="00000-000" value={form.postal_code} onChange={e => changeCep(e.target.value)} />{cepStatus && <small role="status">{cepStatus}</small>}</label>{input("address", "Endereço", { placeholder: "Rua, avenida ou logradouro" })}{input("address_number", "Número", { max: 30, placeholder: "Ex.: 123" })}{input("address_complement", "Complemento", { placeholder: "Apartamento, sala, bloco..." })}</div>}</div>
        <div className="form-block insurance-block"><div className="block-title"><div><h3>Convênio</h3><p>Selecione uma operadora ou deixe em branco para atendimento particular</p></div></div><div className="form-grid patient-grid">
          <label>Buscar operadora<input value={operatorSearch} readOnly={!canEdit} placeholder="Digite o nome ou registro ANS" onChange={e => setOperatorSearch(e.target.value)} /><small>Lista de operadoras ativas da ANS.</small></label>
          <label>Operadora<select value={selectedOperator} disabled={!canEdit} onChange={e => chooseOperator(e.target.value)}><option value="">Sem convênio / particular</option>{legacy && <option value="legacy">{form.health_insurance} (cadastro anterior)</option>}{matches.map(op => <option key={op.id} value={op.id}>{display(op)}</option>)}</select><small>{matches.length} operadoras encontradas.</small></label>
          {input("health_insurance_number", "Número da carteirinha", { placeholder: "Número do beneficiário" })}
        </div></div>
          {error && <p className="error notice" role="alert">{error}</p>}{message && <p className="success notice" role="status">{message}</p>}
          <div className="actions form-actions">{canEdit && <button disabled={saving}>{saving ? "Salvando..." : selected ? "Salvar alterações" : "Cadastrar paciente"} <span aria-hidden="true">→</span></button>}{selected && <button type="button" className="secondary" onClick={clear}>{canEdit ? "Cancelar edição" : "Fechar"}</button>}</div>
        </form></section>}
      <section className="user-list patient-list"><div className="list-heading"><div><span className="section-kicker">VISÃO GERAL</span><h2>Pacientes cadastrados</h2><p>Encontre e acompanhe seus pacientes.</p></div><span className="list-count">{loading ? "..." : `${patients.length} ${patients.length === 1 ? "resultado" : "resultados"}`}</span></div>
        <form className="patient-search" onSubmit={e => { e.preventDefault(); load(search); }}><label><span className="sr-only">Buscar por nome ou CPF</span><input value={search} maxLength={100} placeholder="Buscar por nome ou CPF" onChange={e => setSearch(e.target.value)} /></label><button disabled={loading}>Buscar</button></form>
        {listError && <p className="error notice" role="alert">{listError}</p>}
        {loading ? <p>Carregando...</p> : !listError && (patients.length === 0 ? <div className="empty-state"><span>✳</span><p>Nenhum paciente encontrado.</p></div> : <div className="table-wrap"><table><thead><tr><th>Nome</th><th>CPF</th><th>Telefone</th><th><span className="sr-only">Ações</span></th></tr></thead><tbody>{patients.map(patient => <tr key={patient.id}><td><span className="patient-name"><span className="avatar">{patient.name.charAt(0).toUpperCase()}</span>{patient.name}</span></td><td>{patient.cpf}</td><td>{patient.phone || "—"}</td><td><button className="secondary table-button" onClick={() => select(patient)}>{canEdit ? "Editar" : "Ver dados"}<span className="sr-only"> de {patient.name}</span></button></td></tr>)}</tbody></table></div>)}
      </section>
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
