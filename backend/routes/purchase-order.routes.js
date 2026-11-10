import express from "express";
import { PrismaClient } from "@prisma/client";
import { verifyToken } from "../middleware/auth.middleware.js";

const router = express.Router();
const prisma = new PrismaClient();

// Middleware de autenticación
router.use(verifyToken);

// --- OBTENER TODAS LAS ÓRDENES DE COMPRA ---
router.get("/", async (req, res) => {
  try {
    const purchaseOrders = await prisma.purchaseOrder.findMany({
      include: {
        client: {
          select: { id: true, name: true, email: true }
        },
        invoice: {
          select: { id: true, number: true, status: true }
        },
        items: {
          orderBy: { createdAt: "asc" }
        }
      },
      orderBy: { createdAt: "desc" }
    });

    res.json({
      success: true,
      count: purchaseOrders.length,
      data: purchaseOrders
    });
  } catch (error) {
    console.error("Error al obtener órdenes de compra:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- OBTENER UNA ÓRDEN DE COMPRA ESPECÍFICA ---
router.get("/:id", async (req, res) => {
  try {
    const { id } = req.params;

    const purchaseOrder = await prisma.purchaseOrder.findUnique({
      where: { id },
      include: {
        client: {
          select: { id: true, name: true, email: true, phone: true, address: true }
        },
        invoice: {
          select: { id: true, number: true, total: true, status: true, pdfUrl: true }
        },
        items: {
          orderBy: { createdAt: "asc" }
        }
      }
    });

    if (!purchaseOrder) {
      return res.status(404).json({ error: "Orden de Compra no encontrada" });
    }

    res.json({
      success: true,
      data: purchaseOrder
    });
  } catch (error) {
    console.error("Error al obtener orden de compra:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- CREAR NUEVA ÓRDEN DE COMPRA ---
router.post("/", async (req, res) => {
  try {
    const { number, title, subtotal, taxRate, total, status, clientId, items } = req.body;

    if (!number || !title || !clientId) {
      return res.status(400).json({ error: "Campos obligatorios faltantes: number, title, clientId" });
    }

    const purchaseOrder = await prisma.purchaseOrder.create({
      data: {
        number,
        title,
        subtotal: subtotal || 0,
        taxRate: taxRate || 18,
        taxAmount: 0,
        total: total || 0,
        status: status || "Borrador",
        clientId,
      }
    });

    // Crear ítems si se proporcionaron
    if (items && items.length > 0) {
      for (const item of items) {
        await prisma.purchaseOrderItem.create({
          data: {
            purchaseOrderId: purchaseOrder.id,
            description: item.description,
            quantity: item.quantity || 1,
            unitPrice: item.unitPrice || 0,
            subtotal: item.subtotal || 0
          }
        });
      }
    }

    const updatedPO = await prisma.purchaseOrder.findUnique({
      where: { id: purchaseOrder.id },
      include: { items: { orderBy: { createdAt: "asc" } } }
    });

    res.status(201).json({
      success: true,
      message: "Orden de Compra creada exitosamente",
      data: updatedPO
    });
  } catch (error) {
    console.error("Error al crear orden de compra:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- ACTUALIZAR ÓRDEN DE COMPRA ---
router.put("/:id", async (req, res) => {
  try {
    const { id } = req.params;
    const { status, title, subtotal, taxRate, total } = req.body;

    const updated = await prisma.purchaseOrder.update({
      where: { id },
      data: {
        status,
        title,
        subtotal,
        taxRate,
        total
      }
    });

    res.json({
      success: true,
      message: "Orden de Compra actualizada exitosamente",
      data: updated
    });
  } catch (error) {
    console.error("Error al actualizar orden de compra:", error);
    if (error.code === "P2025") {
      return res.status(404).json({ error: "Orden de Compra no encontrada" });
    }
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- ELIMINAR ÓRDEN DE COMPRA ---
router.delete("/:id", async (req, res) => {
  try {
    const { id } = req.params;

    await prisma.purchaseOrder.delete({
      where: { id }
    });

    res.json({
      success: true,
      message: "Orden de Compra eliminada exitosamente"
    });
  } catch (error) {
    console.error("Error al eliminar orden de compra:", error);
    if (error.code === "P2025") {
      return res.status(404).json({ error: "Orden de Compra no encontrada" });
    }
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- GENERAR FACTURA DESDE ORDEN DE COMPRA ---
router.post("/:id/generate-invoice", async (req, res) => {
  try {
    const { id } = req.params;

    const purchaseOrder = await prisma.purchaseOrder.findUnique({
      where: { id },
      include: { items: true }
    });

    if (!purchaseOrder) {
      return res.status(404).json({ error: "Orden de Compra no encontrada" });
    }

    // Calcular totales
    const subtotal = purchaseOrder.items.reduce((acc, item) => acc + (item.subtotal || 0), 0);
    const taxRate = purchaseOrder.taxRate || 18;
    const taxAmount = (subtotal * taxRate) / 100;
    const total = subtotal + taxAmount;

    // Crear factura
    const invoiceNumber = `FAC-${Date.now().toString().slice(-6)}`;

    const invoice = await prisma.invoice.create({
      data: {
        number: invoiceNumber,
        purchaseOrderId: purchaseOrder.id,
        quotaTotal: subtotal,
        taxAmount,
        total,
        status: "Borrador",
      }
    });

    res.status(201).json({
      success: true,
      message: "Factura generada exitosamente",
      data: {
        invoice,
        subtotal,
        taxAmount,
        total,
        purchaseOrder
      }
    });
  } catch (error) {
    console.error("Error al generar factura:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

// --- OBTENER FACTURA DE UNA ÓRDEN ---
router.get("/:id/invoice", async (req, res) => {
  try {
    const { id } = req.params;

    const purchaseOrder = await prisma.purchaseOrder.findUnique({
      where: { id },
      include: {
        invoice: {
          select: { id: true, number: true, total: true, status: true, pdfUrl: true, createdAt: true }
        }
      }
    });

    if (!purchaseOrder) {
      return res.status(404).json({ error: "Orden de Compra no encontrada" });
    }

    res.json({
      success: true,
      data: purchaseOrder.invoice
    });
  } catch (error) {
    console.error("Error al obtener factura:", error);
    res.status(500).json({ error: "Error interno del servidor" });
  }
});

export default router;