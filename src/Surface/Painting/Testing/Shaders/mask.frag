#version 450

/* MASK: the premultiplied colour through the image's alpha, at the opacity. */

layout(std140, set = 0, binding = 0) uniform Paint {
    vec4 viewport;
    vec4 paint_x;
    vec4 paint_y;
    vec4 color;
    vec4 points;
    vec4 params;
    uvec4 counts;
    vec4 stop_colors[16];
    vec4 stop_offsets[4];
} paint;

layout(set = 0, binding = 1) uniform sampler2D image;

layout(location = 0) in vec2 v_paint;
layout(location = 0) out vec4 out_color;

void main() {
    out_color = paint.color * texture(image, v_paint).a * paint.params.z;
}
