import React, { useState } from "react";
import { useDispatch } from "react-redux";
import { Button } from "../components/Button";
import { Input } from "../components/Input";
import { useNavigate } from "react-router-dom";
import { login } from "../store/authSlice";

export function Login() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [loading, setLoading] = useState(false);
  const dispatch = useDispatch();
  const navigate = useNavigate();

  const handleLogin = async (e) => {
    e.preventDefault();
    setLoading(true);

    try {
      const result = await dispatch(login({ email, password }));
      const { payload } = result;

      if (payload?.error) {
        alert(payload.error);
        setLoading(false);
        return;
      }

      // Guardar token en localStorage
      localStorage.setItem("token", payload.token);
      setLoading(false);

      // Navegar al dashboard
      navigate("/");
    } catch (error) {
      console.error("Error en login:", error);
      alert("Error interno. Por favor intente nuevamente.");
      setLoading(false);
    }
  };

  return (
    <div className="min-h-screen bg-gray-50 flex items-center justify-center p-4">
      <div className="bg-white shadow-2xl rounded-xl w-full max-w-md p-8">
        <div className="text-center mb-8">
          <h2 className="text-3xl font-bold text-slate-800 mb-2">CRM Lite</h2>
          <p className="text-slate-500">Inicia sesión para continuar</p>
        </div>

        <form onSubmit={handleLogin} className="space-y-4">
          <div>
            <label className="block text-sm font-medium text-slate-600 mb-2">Correo Electrónico</label>
            <Input
              type="email"
              placeholder="email@empresa.com"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              required
            />
          </div>

          <div>
            <label className="block text-sm font-medium text-slate-600 mb-2">Contraseña</label>
            <Input
              type="password"
              placeholder="••••••••"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              required
            />
          </div>

          <Button
            type="submit"
            disabled={loading}
            className="w-full py-3 bg-primary-600 hover:bg-primary-700 text-white font-medium transition-colors">
            {loading ? "Iniciando sesión..." : "Iniciar Sesión"}
          </Button>

          <div className="text-center text-sm text-gray-500 mt-3">
            <a href="/register" className="hover:text-primary-600 transition-colors">
              ¿No tienes una cuenta? Regístrate
            </a>
          </div>
        </form>
      </div>
    </div>
  );
}