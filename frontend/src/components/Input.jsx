import React from "react";

export function Input({ 
  type = "text", 
  placeholder = "",
  value,
  onChange,
  disabled,
  className = "",
  ...props 
}) {
  return (
    <input
      type={type}
      placeholder={placeholder}
      value={value}
      onChange={onChange}
      disabled={disabled}
      className={`block w-full rounded-md border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500 bg-white py-2 px-3 text-sm shadow-sm ${className} transition-colors`}
      {...props}
    />
  );
}