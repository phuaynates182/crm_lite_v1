import express from "express";
import cors from "cors";
import dotenv from "dotenv";
import helmet from "helmet";
import mysql from "mysql2/promise";
import authRoutes from "./routes/auth.routes.js";
import quotationRoutes from "./routes/quotation.routes.js";
import purchaseOrderRoutes from "./routes/purchase-order.routes.js";
import clientRoutes from "./routes/client.routes.js";
import path from "path";
import multer from "multer";

// Cargar variables de entorno
dotenv.config();

const app = express();

// Middleware
app.use(helmet());
app.use(cors({ origin: process.env.CORS_ORIGIN || "http://localhost:5173" }));
app.use(express.json({ limit: "10mb" }));
app.use(express.urlencoded({ extended: true }));

// --- RUTAS API ---
app.use("/api/auth", authRoutes);
app.use("/api/quotations", quotationRoutes);
app.use("/api/purchase-orders", purchaseOrderRoutes);
app.use("/api/clients", clientRoutes);

// --- SUBIDA DE ARCHIVOS (Multer) ---
const storage = multer.diskStorage({
  destination: (req, file, cb) => {
    cb(null, "uploads/"); // Carpeta local temporal
  },
  filename: (req, file, cb) => {
    const uniqueSuffix = Date.now() + "-" + Math.round(Math.random() * 1e9);
    cb(null, file.fieldname + "-" + uniqueSuffix + path.extname(file.originalname));
  }
});

const fileFilter = (req, file, cb) => {
  const allowedTypes = ["application/pdf", "image/jpeg", "image/png"];
  if (allowedTypes.includes(file.mimetype)) {
    cb(null, true);
  } else {
    cb(new Error("Tipo de archivo no permitido"), false);
  }
};

app.use(multer({ storage, fileFilter }).single("invoice"));

// --- RUTA DE PRUEBA ---
app.get("/", (req, res) => {
  res.json({ message: "API CRM Lite funcionando correctamente" });
});

// --- MANEJO DE ERRORES ---
app.use((err, req, res, next) => {
  console.error(err.stack);
  const statusCode = err.statusCode || 500;
  res.status(statusCode).json({
    success: false,
    error: err.message || "Error interno del servidor"
  });
});

// --- CONFIGURACIÓN DE BASE DE DATOS ---
const initDb = async () => {
  try {
    const db = await mysql.createConnection(process.env.DATABASE_URL);
    console.log("✅ Conectado a la base de datos MySQL/MariaDB");
    return db;
  } catch (err) {
    console.error("❌ Error conectando a la base de datos:", err.message);
    process.exit(1);
  }
};

// --- CONEXIÓN A BASE DE DATOS Y SERVIDOR ---
const PORT = process.env.PORT || 3000;

initDb().then(() => {
  app.listen(PORT, () => {
    console.log(`🚀 Servidor backend corriendo en http://localhost:${PORT}`);
  });
}).catch((err) => {
  process.exit(1);
});

export default app;