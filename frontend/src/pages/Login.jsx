import { useState } from "react";
import { useNavigate } from "react-router-dom";
import api from "../services/api";

const rolePaths = { admin: "/admin", medico: "/medico", recepcao: "/recepcao", financeiro: "/financeiro" };
export default function Login() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const navigate = useNavigate();
  async function handleLogin(event) {
    event.preventDefault();
    setError("");
    setLoading(true);
    try {
      const { data } = await api.post("/login", { email, password });
      if (!rolePaths[data.user.role]) {
        setError("Este usuário não possui um perfil de acesso válido.");
        return;
      }
      localStorage.setItem("medicore_token", data.token);
      navigate(rolePaths[data.user.role], { replace: true });
    } catch (err) {
      setError(err.response?.status === 401 ? "E-mail ou senha inválidos." : "Não foi possível entrar. Verifique a conexão e tente novamente.");
    } finally { setLoading(false); }
  }
  return <main className="login-page"><section className="login-card">
    <span className="brand">✚ MedCore</span>
    <h1>Bem-vindo de volta</h1><p>Acesse o espaço da sua clínica.</p>
    <form onSubmit={handleLogin}>
      <label>E-mail<input type="email" autoComplete="username" required value={email} onChange={(event) => setEmail(event.target.value)} /></label>
      <label>Senha<input type="password" autoComplete="current-password" required value={password} onChange={(event) => setPassword(event.target.value)} /></label>
      {error && <p className="error" role="alert">{error}</p>}
      <button disabled={loading}>{loading ? "Entrando..." : "Entrar"}</button>
    </form>
  </section></main>;
}
