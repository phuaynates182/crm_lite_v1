import express from "express";
import { PrismaClient } from "@prisma/client";
import { verifyToken } from "../middleware/auth.middleware.js";

const router = express.Router();
const prisma = new PrismaClient();

// Middleware de autenticación
router.use(verifyToken);

// --- OBTENER TODOS LOS CLIENTES ---
router.get("/", async (req, res) => {
  try {
    const clients = await prisma.client.findMany({
      orderBy: { name: "asc" }
    });

    res.json({
      success: true,
      count: clients.length,
      data: clients
    });
  } catch (error) {
    console.error("Error al obtener clientes:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- OBTENER UN CLIENTE ESPECÍFICO ---
router.get("/:id", async (req, res) => {
  try {
    const { id } = req.params;

    const client = await prisma.client.findUnique({
      where: { id },
      include: {
        quotas: {
          include: {
            items: true
          }
        },
        purchaseOrders: {
          include: {
            invoice: {
              select: { number: true, status: true }
            }
          },
          orderBy: { createdAt: "desc" }
        }
      }
    });

    if (!client) {
      return res.status(404).json({ error: "Cliente no encontrado" });
    }

    res.json({
      success: true,
      data: client
    });
  } catch (error) {
    console.error("Error al obtener cliente:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- CREAR NUEVO CLIENTE ---
router.post("/", async (req, res) => {
  try {
    const { name, email, phone, address, taxId } = req.body;

    if (!name) {
      return res.status(400).json({ error: "El nombre del cliente es obligatorio" });
    }

    const client = await prisma.client.create({
      data: {
        name,
        email,
        phone,
        address,
        taxId
      }
    });

    res.status(201).json({
      success: true,
      message: "Cliente creado exitosamente",
      data: client
    });
  } catch (error) {
    console.error("Error al crear cliente:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- ACTUALIZAR CLIENTE ---
router.put("/:id", async (req, res) => {
  try {
    const { id } = req.params;
    const { name, email, phone, address, taxId } = req.body;

    const updated = await prisma.client.update({
      where: { id },
      data: {
        name,
        email,
        phone,
        address,
        taxId
      }
    });

    res.json({
      success: true,
      message: "Cliente actualizado exitosamente",
      data: updated
    });
  } catch (error) {
    console.error("Error al actualizar cliente:", error);
    if (error.code === "P2025") {
      return res.status(404).json({ error: "Cliente no encontrado" });
    }
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- ELIMINAR CLIENTE ---
router.delete("/:id", async (req, res) => {
  try {
    const { id } = req.params;

    await prisma.client.delete({
      where: { id }
    });

    res.json({
      success: true,
      message: "Cliente eliminado exitosamente"
    });
  } catch (error) {
    console.error("Error al eliminar cliente:", error);
    if (error.code === "P2025") {
      return res.status(404).json({ error: "Cliente no encontrado" });
    }
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

export default router;