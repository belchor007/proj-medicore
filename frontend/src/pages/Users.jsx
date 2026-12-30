import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import api from "../services/api";

const roles = { admin: "Administrador", medico: "Médico", recepcao: "Recepção", financeiro: "Financeiro" };
const emptyForm = { name: "", email: "", role: "recepcao", password: "", is_active: true, is_sector_manager: false };

export default function Users({ currentUser }) {
  const [users, setUsers] = useState([]);
  const [form, setForm] = useState(emptyForm);
  const [editing, setEditing] = useState(null);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const navigate = useNavigate();

  async function load() {
    try {
      const { data } = await api.get("/users");
      setUsers(data);
    } catch { setError("Não foi possível carregar os usuários. Verifique sua conexão e tente novamente."); }
    finally { setLoading(false); }
  }
  useEffect(() => {
    let active = true;
    api.get("/users").then(({ data }) => { if (active) setUsers(data); })
      .catch(() => { if (active) setError("Não foi possível carregar os usuários. Verifique sua conexão e tente novamente."); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  function edit(user) {
    setEditing(user.id);
    setForm({ name: user.name, email: user.email, role: user.role, is_active: user.is_active, is_sector_manager: user.is_sector_manager, password: "" });
    setError(""); setMessage("");
    window.scrollTo({ top: 0, behavior: "smooth" });
  }
  function cancel() { setEditing(null); setForm(emptyForm); setError(""); }
  async function save(event) {
    event.preventDefault();
    setError(""); setMessage(""); setSaving(true);
    try {
      const response = editing ? await api.put(`/users/${editing}`, form) : await api.post("/users", form);
      if (editing === currentUser.id && form.password && response.status !== 202) {
        localStorage.removeItem("medicore_token");
        navigate("/", { replace: true });
        return;
      }
      cancel(); setMessage(response.status === 202 ? "Alteração de acesso enviada para aprovação. A conta ainda não foi alterada." : editing ? "Usuário atualizado." : "Usuário cadastrado.");
      await load();
    } catch (err) {
      const errors = err.response?.data?.errors;
      setError(errors ? Object.values(errors).flat().join(" ") : err.response?.data?.message || "Não foi possível salvar. Verifique a conexão e tente novamente.");
    } finally { setSaving(false); }
  }
  const ownAccount = editing === currentUser.id;
  return <div className="app-shell"><header><span className="brand">✚ MedCore</span><Link to="/admin">Voltar ao painel</Link></header>
    <main className="content users-page"><span className="eyebrow">Administração</span><h1>Usuários e permissões</h1><p>Cadastre os profissionais e organize o acesso à clínica.</p>
      <section className="user-form"><h2>{editing ? "Editar usuário" : "Novo usuário"}</h2>
        <form onSubmit={save}>
          <div className="form-grid user-fields">
            <label>Nome<input required maxLength={255} value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} /></label>
            <label>E-mail<input required type="email" maxLength={255} value={form.email} onChange={e => setForm({ ...form, email: e.target.value })} /></label>
            <label>Perfil<select value={form.role} disabled={ownAccount} onChange={e => setForm({ ...form, role: e.target.value, is_sector_manager: false })}>{Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}</select></label>
            <label>{editing ? "Nova senha (opcional)" : "Senha inicial"}<input type="password" autoComplete="new-password" required={!editing} minLength={12} maxLength={255} value={form.password} onChange={e => setForm({ ...form, password: e.target.value })} /><small>Mínimo de 12 caracteres.</small></label>
          </div>
          {editing && <label className="checkbox"><input type="checkbox" checked={form.is_active} disabled={ownAccount} onChange={e => setForm({ ...form, is_active: e.target.checked })} /> Conta ativa</label>}
          <label className="checkbox"><input type="checkbox" checked={form.is_sector_manager} disabled={ownAccount} onChange={e => setForm({ ...form, is_sector_manager: e.target.checked })} /> Responsável por aprovar solicitações do próprio setor</label>
          <p>O responsável precisa ser outra pessoa, com uma conta ativa no mesmo setor. Ao mudar de setor, a função de responsável é removida.</p>
          {ownAccount && <p>Para manter seu acesso, outro administrador deve alterar seu perfil ou desativar sua conta. Alterar sua senha encerrará sua sessão.</p>}
          {error && <p className="error" role="alert">{error}</p>}{message && <p className="success" role="status">{message}</p>}
          <div className="actions"><button disabled={saving}>{saving ? "Salvando..." : editing ? "Salvar alterações" : "Cadastrar usuário"}</button>{editing && <button type="button" className="secondary" onClick={cancel}>Cancelar</button>}</div>
        </form>
      </section>
      <section className="user-list"><h2>Usuários cadastrados</h2>{loading ? <p>Carregando...</p> : users.length === 0 ? <p>Nenhum usuário encontrado.</p> : <div className="table-wrap"><table><thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Situação</th><th><span className="sr-only">Ações</span></th></tr></thead><tbody>{users.map(user => <tr key={user.id}><td>{user.name}</td><td>{user.email}</td><td>{roles[user.role] || user.role}{user.is_sector_manager ? " · Responsável" : ""}</td><td>{user.is_active ? "Ativo" : "Inativo"}</td><td><button className="secondary" onClick={() => edit(user)}>Editar<span className="sr-only"> {user.name}</span></button></td></tr>)}</tbody></table></div>}</section>
    </main></div>;
}
