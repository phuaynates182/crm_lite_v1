import React from "react";

export function Button({ 
  variant = "primary", 
  size = "md", 
  className = "",
  onClick,
  type = "button",
  ...props 
}) {
  const variantStyles = {
    primary: "bg-primary-600 hover:bg-primary-700 text-white",
    outline: "border border-primary-600 text-primary-600 hover:bg-primary-50",
    danger: "bg-error-600 hover:bg-error-700 text-white"
  };

  const sizeStyles = {
    sm: "text-sm py-1.5 px-3",
    md: "text-base py-2 px-4",
    lg: "text-lg py-3 px-6"
  };

  return (
    <button
      type={type}
      onClick={onClick}
      className={`inline-flex items-center gap-2 ${variantStyles[variant]} ${sizeStyles[size]} rounded ${className} transition-colors`}
      {...props}
    >
      {props.children}
    </button>
  );
}