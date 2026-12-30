import { useEffect, useState } from "react";
import api from "./api";

export function useClinicName() {
  const [name, setName] = useState("");
  useEffect(() => {
    let active = true, sequence = 0;
    const load = () => {
      const id = ++sequence;
      api.get("/clinic/public-profile").then(({ data }) => { if (active && id === sequence) setName(data.name || ""); })
        .catch(() => { if (active && id === sequence) setName(""); });
    };
    load();
    const timer = setInterval(load, 30000);
    return () => { active = false; clearInterval(timer); };
  }, []);
  return name;
}
