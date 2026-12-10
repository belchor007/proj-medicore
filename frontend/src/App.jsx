import { useEffect, useState } from "react";
import AppRoutes from "./routes/AppRoutes";

function App() {
  const [dark, setDark] = useState(() => {
    const saved = localStorage.getItem("medcore_theme");
    return saved ? saved === "dark" : window.matchMedia("(prefers-color-scheme: dark)").matches;
  });

  useEffect(() => {
    document.documentElement.dataset.theme = dark ? "dark" : "light";
    localStorage.setItem("medcore_theme", dark ? "dark" : "light");
  }, [dark]);

  return <><AppRoutes /><button type="button" className="theme-toggle" onClick={() => setDark(!dark)} aria-label={dark ? "Ativar modo claro" : "Ativar modo escuro"} title={dark ? "Ativar modo claro" : "Ativar modo escuro"}><span aria-hidden="true">{dark ? "☀" : "☾"}</span><span>{dark ? "Modo claro" : "Modo escuro"}</span></button></>;
}

export default App;
