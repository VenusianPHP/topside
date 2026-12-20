#version 450

/* COVERAGE: marks the stencil. Colour is not written while it runs. */

layout(location = 0) in vec2 v_paint;
layout(location = 0) out vec4 out_color;

void main() {
    out_color = vec4(0.0);
}
