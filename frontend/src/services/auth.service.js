import axios from "axios";

// Configurar axios con base URL
const api = axios.create({
  baseURL: process.env.REACT_APP_API_URL || "http://localhost:3000/api",
});

// Interceptor para agregar token a cada petición
api.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem("token");
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => Promise.reject(error)
);

export const apiRegister = async (userData) => {
  const response = await api.post("/auth/register", userData);
  return response;
};

export const apiLogin = async (credentials) => {
  const response = await api.post("/auth/login", credentials);
  return response;
};

export const apiLogout = async () => {
  // Limpiar token del lado del cliente
  localStorage.removeItem("token");
  api.defaults.headers.common["Authorization"] = "";
};

export const apiGetCurrentUser = async (token) => {
  const response = await api.get("/auth/me", {
    headers: { Authorization: `Bearer ${token}` }
  });
  return response;
};

export { api };