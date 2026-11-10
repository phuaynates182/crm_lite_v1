import React from "react";

export function Select({ 
  value,
  onChange,
  disabled,
  className = "",
  ...props 
}) {
  return (
    <select
      value={value}
      onChange={(e) => onChange(e.target.value)}
      disabled={disabled}
      className={`block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 py-2 px-3 text-sm ${className} transition-colors`}
      {...props}
    >
      <option value="" disabled>
        Seleccione una opción
      </option>
    </select>
  );
}