"use client"

import * as React from "react"
import { cn } from "cn"
import { Label as LabelPrimitive } from "radix-ui"

function RequiredMark() {
  return (
    <span aria-hidden="true" className="required-mark">
      *
    </span>
  )
}

function Label({
  className,
  children,
  ...props
}: React.ComponentProps<typeof LabelPrimitive.Root>) {
  const parts = React.Children.toArray(children)

  if (typeof parts[0] === "string") {
    parts[0] = (
      <span key="label-text">
        {parts[0]}
        <RequiredMark />
      </span>
    )
  } else {
    parts.push(<RequiredMark key="required-mark" />)
  }

  return (
    <LabelPrimitive.Root
      data-slot="label"
      className={cn(
        "flex items-center gap-2 text-sm leading-none font-medium select-none group-data-[disabled=true]:pointer-events-none group-data-[disabled=true]:opacity-50 peer-disabled:cursor-not-allowed peer-disabled:opacity-50",
        className
      )}
      {...props}
    >
      {parts}
    </LabelPrimitive.Root>
  )
}

export { Label }
