import React from "react";

export function Table({ children }) {
  return <table className="w-full text-sm text-slate-700 capitalize min-w-table">{children}</table>;
}

export function TableTitle({ children }) {
  return (
    <thead className="border-b border-gray-200 bg-gray-50">
      <tr>{children}</tr>
    </thead>
  );
}

export function TableHeader({ children, className = "" }) {
  return (
    <th className={className}>{children}</th>
  );
}

export function TableRow({ children, className = "" }) {
  return (
    <tr className={`border-b border-gray-100 hover:bg-gray-50 ${className}`}>
      {children}
    </tr>
  );
}

export function TableCell({ children, className = "" }) {
  return (
    <td className={className}>{children}</td>
  );
}