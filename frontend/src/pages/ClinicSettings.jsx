import { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";

const empty = { name: "", legal_name: "", cnpj: "", phone: "", email: "", postal_code: "", address: "", address_number: "", address_complement: "", district: "", city: "", state: "" };
const states = ["AC", "AL", "AP", "AM", "BA", "CE", "DF", "ES", "GO", "MA", "MT", "MS", "MG", "PA", "PB", "PR", "PE", "PI", "RJ", "RN", "RS", "RO", "RR", "SC", "SP", "SE", "TO"];
const formValues = settings => Object.fromEntries(Object.keys(empty).map(key => [key, settings[key] ?? ""]));

export default function ClinicSettings({ user }) {
  const [settings, setSettings] = useState(null);
  const [form, setForm] = useState(empty);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [revision, setRevision] = useState(0);
  useEffect(() => {
    let active = true;
    api.get("/clinic/settings").then(({ data }) => { if (active) { setSettings(data.settings); setForm(formValues(data.settings)); setError(""); } })
      .catch(() => { if (active) { setSettings(null); setError("Não foi possível carregar as configurações. Tente novamente."); } })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [revision]);

  function reload() { setLoading(true); setMessage(""); setRevision(value => value + 1); }
  function input(key, label, options = {}) {
    return <label>{label}{options.required && <span className="required"> *</span>}<input type={options.type || "text"} maxLength={options.max || 255} required={options.required} value={form[key]} placeholder={options.placeholder} onChange={event => setForm(current => ({ ...current, [key]: key === "cnpj" ? event.target.value.toUpperCase() : event.target.value }))} />{options.hint && <small>{options.hint}</small>}</label>;
  }
  async function save(event) {
    event.preventDefault();
    if (saving || !settings) return;
    setSaving(true); setError(""); setMessage("");
    try {
      const response = await api.put("/clinic/settings", { ...form, expected_version: settings.version });
      if (response.status === 202) { setMessage("Solicitação enviada. Os dados atuais continuarão em uso até a aprovação de outro responsável administrativo."); setForm(formValues(settings)); }
      else { setSettings(response.data.settings); setForm(formValues(response.data.settings)); setMessage("Não há alterações para enviar."); }
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors).flat().join(" ") : err.response?.data?.message || "Não foi possível enviar as configurações. Tente novamente.");
    } finally { setSaving(false); }
  }
  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to="/admin"><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to="/admin">← <span>Voltar ao painel</span></Link></div></header>
    <main className="content patient-content"><div className="breadcrumb"><Link to="/admin">Início</Link><span>/</span><strong>Configurações da clínica</strong></div><div className="page-heading"><div><span className="eyebrow">ADMINISTRAÇÃO</span><h1>Sua clínica<span className="heading-dot">.</span></h1><p>Identificação e contato em um só lugar.</p></div><div className="heading-badge"><span>◷</span> Horário de Brasília</div></div>
      {loading ? <p role="status">Carregando configurações...</p> : !settings ? <section className="user-list"><p className="error notice" role="alert">{error}</p><button type="button" className="secondary" onClick={reload}>Tentar novamente</button></section> : <section className="user-form patient-form clinic-settings"><div className="section-heading"><div className="section-icon">✚</div><div><span className="section-kicker">DADOS DA CLÍNICA</span><h2>Identidade e contato</h2><p>O nome da clínica aparece nos painéis e no telão de senhas.</p></div><span className="required-note">* Campo obrigatório</span></div>
        <div className="clinic-approval-note">Alterações, inclusive o primeiro cadastro, precisam da aprovação de outro responsável do setor administrativo. <Link to="/aprovacoes">Ver solicitações →</Link></div>
        <form onSubmit={save}><div className="form-block"><div className="block-title"><div><h3>Identificação</h3><p>Informações principais da unidade.</p></div></div><div className="form-grid patient-grid">
          {input("name", "Nome da clínica", { required: true, max: 150, placeholder: "Nome exibido nos painéis" })}{input("legal_name", "Razão social", { max: 200 })}{input("cnpj", "CNPJ", { max: 18, placeholder: "00.000.000/0000-00", hint: "O sistema verifica apenas o formato, não a validade do cadastro." })}
        </div></div><div className="form-block"><div className="block-title"><div><h3>Contato</h3><p>Dados para a equipe consultar.</p></div></div><div className="form-grid patient-grid">
          {input("phone", "Telefone", { type: "tel", max: 30, placeholder: "(00) 00000-0000" })}{input("email", "E-mail", { type: "email", placeholder: "contato@exemplo.com" })}
        </div></div><div className="form-block"><div className="block-title"><div><h3>Endereço</h3><p>Preenchimento manual dos dados da unidade.</p></div></div><div className="form-grid patient-grid">
          {input("postal_code", "CEP", { max: 9, placeholder: "00000-000" })}{input("address", "Endereço", { placeholder: "Rua, avenida ou logradouro" })}{input("address_number", "Número", { max: 30 })}{input("address_complement", "Complemento")}{input("district", "Bairro", { max: 150 })}{input("city", "Cidade", { max: 150 })}<label>UF<select value={form.state} onChange={event => setForm(current => ({ ...current, state: event.target.value }))}><option value="">Selecione</option>{states.map(state => <option key={state} value={state}>{state}</option>)}</select></label>
        </div></div><p className="clinic-timezone">Os horários da agenda continuam no fuso de Brasília e não são alterados por este cadastro.</p>{error && <p className="error notice" role="alert">{error}</p>}{message && <p className="success notice" role="status">{message}</p>}<div className="actions form-actions"><button disabled={saving}>{saving ? "Enviando..." : "Solicitar aprovação"}</button><button type="button" className="secondary" disabled={saving} onClick={reload}>Recarregar dados atuais</button></div></form>
      </section>}</main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}
