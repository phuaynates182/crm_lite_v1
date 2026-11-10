import express from "express";
import { PrismaClient } from "@prisma/client";
import { verifyToken } from "../middleware/auth.middleware.js";

const router = express.Router();
const prisma = new PrismaClient();

// --- MIDDLEWARE: Verificar autenticación ---
function authMiddleware(req, res, next) {
  try {
    const authHeader = req.headers.authorization;
    if (!authHeader || !authHeader.startsWith("Bearer ")) {
      return res.status(401).json({ error: "Token no proporcionado" });
    }

    const token = authHeader.split(" ")[1];
    const payload = jwt.verify(token, process.env.JWT_SECRET || "crm-lite-secret-key");
    req.user = payload;
    next();
  } catch (error) {
    res.status(401).json({ error: "Token inválido o expirado" });
  }
}

// --- OBTENER TODAS LAS COTIZACIONES ---
router.get("/", authMiddleware, async (req, res) => {
  try {
    const quotas = await prisma.quotation.findMany({
      include: {
        client: {
          select: { id: true, name: true, email: true }
        }
      },
      orderBy: { createdAt: "desc" }
    });

    res.json({
      success: true,
      count: quotas.length,
      data: quotas
    });
  } catch (error) {
    console.error("Error al obtener cotizaciones:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- OBTENER UNA COTIZACIÓN ESPECÍFICA ---
router.get("/:id", authMiddleware, async (req, res) => {
  try {
    const { id } = req.params;

    const quotation = await prisma.quotation.findUnique({
      where: { id },
      include: {
        client: {
          select: { id: true, name: true, email: true, phone: true, address: true }
        },
        items: {
          orderBy: { createdAt: "asc" }
        }
      }
    });

    if (!quotation) {
      return res.status(404).json({ error: "Cotización no encontrada" });
    }

    res.json({
      success: true,
      data: quotation
    });
  } catch (error) {
    console.error("Error al obtener cotización:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- CREAR NUEVA COTIZACIÓN ---
router.post("/", authMiddleware, async (req, res) => {
  try {
    const { number, title, subtotal, taxRate, total, status, validity, clientId, items } = req.body;

    if (!number || !title || !clientId) {
      return res.status(400).json({ error: "Campos obligatorios faltantes: number, title, clientId" });
    }

    // Crear cotización
    const quotation = await prisma.quotation.create({
      data: {
        number,
        title,
        subtotal: subtotal || 0,
        taxRate: taxRate || 18,
        taxAmount: 0, // Se calculará después o en el frontend
        total: total || 0,
        status: status || "Borrador",
        validity: validity || "30 días",
        clientId,
        createdBy: req.user.userId
      }
    });

    // Crear ítems si se proporcionaron
    if (items && items.length > 0) {
      for (const item of items) {
        await prisma.quotationItem.create({
          data: {
            quotationId: quotation.id,
            description: item.description,
            quantity: item.quantity || 1,
            unitPrice: item.unitPrice || 0,
            subtotal: item.subtotal || 0
          }
        });
      }
    }

    // Recalcular totales
    const updatedQuotation = await prisma.quotation.findUnique({
      where: { id: quotation.id },
      include: {
        items: { orderBy: { createdAt: "asc" } }
      }
    });

    res.status(201).json({
      success: true,
      message: "Cotización creada exitosamente",
      data: updatedQuotation
    });
  } catch (error) {
    console.error("Error al crear cotización:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- ACTUALIZAR COTIZACIÓN ---
router.put("/:id", authMiddleware, async (req, res) => {
  try {
    const { id } = req.params;
    const { status, title, subtotal, taxRate, total, validity } = req.body;

    const updated = await prisma.quotation.update({
      where: { id },
      data: {
        status,
        title,
        subtotal,
        taxRate,
        total,
        validity
      }
    });

    res.json({
      success: true,
      message: "Cotización actualizada exitosamente",
      data: updated
    });
  } catch (error) {
    console.error("Error al actualizar cotización:", error);
    if (error.code === "P2025") {
      return res.status(404).json({ error: "Cotización no encontrada" });
    }
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- ELIMINAR COTIZACIÓN ---
router.delete("/:id", authMiddleware, async (req, res) => {
  try {
    const { id } = req.params;

    await prisma.quotation.delete({
      where: { id }
    });

    res.json({
      success: true,
      message: "Cotización eliminada exitosamente"
    });
  } catch (error) {
    console.error("Error al eliminar cotización:", error);
    if (error.code === "P2025") {
      return res.status(404).json({ error: "Cotización no encontrada" });
    }
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- CONVERTIR COTIZACIÓN A ORDEN DE COMPRA ---
router.post("/:id/convert-to-po", authMiddleware, async (req, res) => {
  try {
    const { id } = req.params;

    // Verificar que la cotización existe y tiene estado "Aprobada"
    const quotation = await prisma.quotation.findUnique({
      where: { id }
    });

    if (!quotation) {
      return res.status(404).json({ error: "Cotización no encontrada" });
    }

    if (quotation.status !== "Aprobada") {
      return res.status(400).json({ error: "Solo se pueden convertir cotizaciones Aprobadas a Órdenes de Compra" });
    }

    // Crear orden de compra a partir de la cotización
    const purchaseOrder = await prisma.purchaseOrder.create({
      data: {
        number: `OC-${quotation.number.split("-")[1] || Date.now()}`,
        title: quotation.title,
        subtotal: quotation.subtotal,
        taxRate: quotation.taxRate,
        taxAmount: 0,
        total: quotation.total,
        status: "Borrador",
        quotationId: quotation.id,
        clientId: quotation.clientId,
        createdBy: req.user.userId
      }
    });

    // Copiar ítems de la cotización a la orden de compra
    const items = await prisma.quotationItem.findMany({
      where: { quotationId: quotation.id }
    });

    for (const item of items) {
      await prisma.purchaseOrderItem.create({
        data: {
          purchaseOrderId: purchaseOrder.id,
          description: item.description,
          quantity: item.quantity,
          unitPrice: item.unitPrice,
          subtotal: item.subtotal
        }
      });
    }

    res.json({
      success: true,
      message: "Orden de Compra generada exitosamente a partir de la cotización Aprobada",
      data: purchaseOrder
    });
  } catch (error) {
    console.error("Error al convertir cotización a OC:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

export default router;